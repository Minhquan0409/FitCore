<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Member;
use App\Models\PtSessionRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buổi PT. Số còn lại = số buổi của gói trừ các buổi chưa hoàn lại. Mọi thao tác đi qua khóa tài khoản
 * hội viên (cùng khóa với gói tập và phân công) nên không trừ quá số buổi.
 */
class PtSessionService
{
    public function __construct(private SubscriptionService $subscriptions, private ActivityLogger $activity) {}

    /**
     * Trừ một buổi vào gói đang hiệu lực hết hạn sớm nhất. Gửi lại cùng khóa không trừ thêm.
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

            $subscription = $member->subscriptions()
                ->activeOn()
                ->withPtBalance()
                ->orderBy('end_date')
                ->orderBy('id')
                ->first();

            if (! $subscription) {
                $this->reject('member', 'Hội viên không còn buổi PT trong gói đang hiệu lực.');
            }

            $record = PtSessionRecord::create([
                'subscription_id' => $subscription->id,
                'member_id' => $member->id,
                'trainer_id' => $trainerId,
                'performed_at' => now(),
                'note' => $note,
                'idempotency_key' => $idempotencyKey,
                'recorded_by' => $actor->id,
            ]);
            $this->activity->record('pt_session.recorded', $record, actor: $actor);

            return $record;
        }, SubscriptionService::ATTEMPTS);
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

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
