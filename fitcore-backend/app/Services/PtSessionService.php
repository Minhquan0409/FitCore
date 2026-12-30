<?php

namespace App\Services;

use App\Enums\Role;
use App\Events\PtSessionRecorded;
use App\Models\Member;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buổi PT. Số còn lại = số buổi của gói trừ các buổi chưa hoàn lại. Mọi thao tác đi qua khóa tài khoản
 * hội viên (cùng khóa với gói tập và phân công) nên không trừ quá số buổi.
 */
class PtSessionService
{
    public function __construct(
        private SubscriptionService $subscriptions,
        private ActivityLogger $activity,
        private PtAppointmentCoverage $appointments,
    ) {}

    /**
     * Ghi trực tiếp một buổi không hẹn trước. Gửi lại cùng khóa không trừ thêm.
     * Huấn luyện viên chỉ ghi được cho hội viên đang được phân công cho mình.
     *
     * @throws ValidationException
     */
    public function record(Member $member, User $actor, string $idempotencyKey, ?string $note = null): PtSessionRecord
    {
        return DB::transaction(function () use ($member, $actor, $idempotencyKey, $note) {
            $account = $this->subscriptions->lockAccount($member);

            $existing = PtSessionRecord::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                if ($existing->member_id !== $member->id) {
                    $this->reject('member', 'Yêu cầu này đã được dùng cho hội viên khác, hãy mở lại biểu mẫu.');
                }

                return $existing;
            }

            if (! $account->isActive()) {
                $this->reject('member', 'Hội viên đã ngừng hoạt động.');
            }

            // Đọc lại phân công sau khi khóa: phân công có thể vừa kết thúc.
            $trainerId = $member->currentAssignment()->value('trainer_id');

            if ($actor->hasRole(Role::Trainer) && ($trainerId === null || $trainerId !== $actor->trainer?->id)) {
                $this->reject('member', 'Hội viên không còn được phân công cho bạn.');
            }

            $this->ensureNoAppointmentToday($member);

            if ($actor->hasRole(Role::Trainer)) {
                $this->ensureNoDirectRecordToday($member, $actor);
            }

            $record = $this->deduct($member, $actor, $idempotencyKey, now(), $trainerId, $note);
            $this->appointments->releaseUncovered($member, $actor);

            return $record;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Trừ một buổi vào gói còn hiệu lực ngày $performedAt, hết hạn sớm nhất.
     * Phải gọi bên trong transaction đã khóa tài khoản hội viên.
     *
     * @throws ValidationException
     */
    public function deduct(Member $member, User $actor, string $idempotencyKey, CarbonInterface $performedAt, ?int $trainerId, ?string $note): PtSessionRecord
    {
        $subscription = $this->packageFor($member, $performedAt);

        if (! $subscription) {
            $this->reject('member', 'Hội viên không còn buổi PT trong gói đang hiệu lực.');
        }

        $record = PtSessionRecord::create([
            'subscription_id' => $subscription->id,
            'member_id' => $member->id,
            'trainer_id' => $trainerId,
            'performed_at' => $performedAt,
            'note' => $note,
            'idempotency_key' => $idempotencyKey,
            'recorded_by' => $actor->id,
        ]);
        $this->activity->record('pt_session.recorded', $record, actor: $actor);
        PtSessionRecorded::dispatch($record);

        return $record;
    }

    /**
     * Hoàn lại buổi ghi nhầm; bản ghi được giữ kèm người hoàn và lý do.
     *
     * @throws ValidationException
     */
    public function void(PtSessionRecord $record, string $reason, User $actor): PtSessionRecord
    {
        $member = $record->member;

        return DB::transaction(function () use ($record, $member, $reason, $actor) {
            $this->subscriptions->lockAccount($member);
            $record = PtSessionRecord::query()->lockForUpdate()->findOrFail($record->id);

            if ($record->voided_at !== null) {
                $this->reject('reason', 'Buổi này đã được hoàn lại.');
            }

            $record->forceFill(['voided_at' => now(), 'voided_by' => $actor->id, 'void_reason' => $reason])->save();
            $this->activity->record('pt_session.voided', $record, ['reason' => $reason], $actor);

            return $record;
        }, SubscriptionService::ATTEMPTS);
    }

    /** Gói mà buổi tập ngày $date sẽ trừ vào: còn hiệu lực, còn buổi, hết hạn sớm nhất. */
    public function packageFor(Member $member, CarbonInterface $date): ?Subscription
    {
        return $member->subscriptions()
            ->activeOn($date)
            ->withPtBalance()
            ->orderBy('end_date')
            ->orderBy('id')
            ->first();
    }

    /** Buổi có hẹn trước phải xác nhận ở lịch hẹn, để một buổi tập không bị trừ hai lần. */
    private function ensureNoAppointmentToday(Member $member): void
    {
        $appointment = $member->ptAppointments()
            ->scheduled()
            ->overlapping(today(), today()->addDay())
            ->orderBy('starts_at')
            ->first();

        if ($appointment) {
            $this->reject('member', "Hội viên có lịch PT lúc {$appointment->starts_at->format('H:i')} hôm nay. Hãy bấm Hoàn thành ở lịch đó, hoặc hủy lịch trước.");
        }
    }

    /** Huấn luyện viên tự ghi trực tiếp tối đa một buổi cho mỗi hội viên mỗi ngày (chống ghi khống). */
    private function ensureNoDirectRecordToday(Member $member, User $actor): void
    {
        $recorded = PtSessionRecord::query()
            ->where('member_id', $member->id)
            ->where('recorded_by', $actor->id)
            ->whereNull('voided_at')
            ->where('idempotency_key', 'not like', 'appointment:%')
            ->whereBetween('performed_at', [today(), today()->endOfDay()])
            ->exists();

        if ($recorded) {
            $this->reject('member', 'Bạn đã ghi một buổi cho hội viên này hôm nay. Nếu cần ghi thêm, hãy nhờ quản trị viên.');
        }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
