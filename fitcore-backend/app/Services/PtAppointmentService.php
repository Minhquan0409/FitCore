<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\PtAppointmentStatus;
use App\Enums\Role;
use App\Events\PtAppointmentScheduled;
use App\Models\ClassSession;
use App\Models\Member;
use App\Models\PtAppointment;
use App\Models\Trainer;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vòng đời lịch hẹn PT: scheduled → completed | absent | cancelled. Chỉ "hoàn thành" mới trừ buổi;
 * vắng mặt và hủy không trừ. Thứ tự khóa: tài khoản hội viên → huấn luyện viên → lịch.
 */
class PtAppointmentService
{
    /** Thời lượng (phút) được chọn khi xếp lịch. */
    public const DURATIONS = [30, 45, 60, 90, 120];

    public function __construct(
        private SubscriptionService $subscriptions,
        private PtSessionService $sessions,
        private PtAppointmentCoverage $coverage,
        private ActivityLogger $activity,
    ) {}

    /**
     * Huấn luyện viên của lịch là người đang được phân công cho hội viên.
     *
     * @throws ValidationException
     */
    public function schedule(Member $member, User $actor, CarbonInterface $startsAt, int $minutes, ?string $note = null): PtAppointment
    {
        $endsAt = $startsAt->copy()->addMinutes($minutes);

        return DB::transaction(function () use ($member, $actor, $startsAt, $endsAt, $note) {
            if (! $this->subscriptions->lockAccount($member)->isActive()) {
                $this->reject('member_id', 'Hội viên đã ngừng hoạt động.');
            }

            // Đọc lại phân công sau khi khóa: phân công có thể vừa kết thúc.
            $trainerId = $member->currentAssignment()->value('trainer_id');

            if ($trainerId === null) {
                $this->reject('member_id', 'Hội viên chưa được phân công huấn luyện viên.');
            }

            $this->ensureActsFor($actor, $trainerId, 'member_id');
            $this->validateTime($startsAt, $endsAt);

            // Khóa huấn luyện viên (cùng khóa với xếp lịch lớp) rồi mới xét trùng giờ.
            if (! Trainer::query()->with('user')->lockForUpdate()->findOrFail($trainerId)->user->isActive()) {
                $this->reject('member_id', 'Huấn luyện viên phụ trách đã ngừng hoạt động.');
            }

            $appointment = new PtAppointment([
                'member_id' => $member->id,
                'trainer_id' => $trainerId,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'note' => $note,
                'created_by' => $actor->id,
            ]);
            $this->ensureBookable($member, $appointment);

            $appointment->save();
            $this->activity->record('pt_appointment.scheduled', $appointment, actor: $actor);

            PtAppointmentScheduled::dispatch($appointment);

            return $appointment;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Trừ một buổi vào gói còn hiệu lực ở ngày hẹn, ghi theo giờ hẹn dù xác nhận muộn.
     *
     * @throws ValidationException
     */
    public function complete(PtAppointment $appointment, User $actor): PtAppointment
    {
        return $this->close($appointment, $actor, function (PtAppointment $appointment, Member $member, bool $memberActive) use ($actor) {
            $this->ensureStarted($appointment);

            if (! $memberActive) {
                $this->reject('appointment', 'Hội viên đã ngừng hoạt động.');
            }

            // Khóa có dấu ":" nên không trùng được với khóa do trình duyệt gửi (chỉ chữ, số, gạch).
            $record = $this->sessions->deduct(
                $member,
                $actor,
                "appointment:{$appointment->id}",
                $appointment->starts_at,
                $appointment->trainer_id,
                $appointment->note,
            );

            $this->finish($appointment, PtAppointmentStatus::Completed, $actor, ['pt_session_record_id' => $record->id]);
            $this->activity->record('pt_appointment.completed', $appointment, actor: $actor);
        });
    }

    /**
     * Lịch chưa lưu có xếp được không: không trùng giờ và còn buổi. Không xét giờ trong tương lai,
     * phân công hay quyền. Phải gọi bên trong transaction đã khóa tài khoản hội viên.
     *
     * @throws ValidationException
     */
    public function ensureBookable(Member $member, PtAppointment $appointment): void
    {
        $this->ensureFree($member, $appointment->trainer_id, $appointment->starts_at, $appointment->ends_at);
        $this->ensureSessionLeft($member, $appointment);
    }

    /** @throws ValidationException */
    public function markAbsent(PtAppointment $appointment, User $actor): PtAppointment
    {
        return $this->close($appointment, $actor, function (PtAppointment $appointment) use ($actor) {
            $this->ensureStarted($appointment);
            $this->finish($appointment, PtAppointmentStatus::Absent, $actor);
            $this->activity->record('pt_appointment.absent', $appointment, actor: $actor);
        });
    }

    /** @throws ValidationException */
    public function cancel(PtAppointment $appointment, string $reason, User $actor): PtAppointment
    {
        return $this->close($appointment, $actor, fn (PtAppointment $appointment) => $this->coverage->cancel($appointment, $reason, $actor));
    }

    /** Khóa, đọc lại lịch và chỉ cho xử lý lịch còn đang chờ, nên mỗi lịch chỉ kết thúc một lần. */
    private function close(PtAppointment $appointment, User $actor, Closure $action): PtAppointment
    {
        $member = $appointment->member;

        return DB::transaction(function () use ($appointment, $member, $actor, $action) {
            $account = $this->subscriptions->lockAccount($member);
            $appointment = PtAppointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if (! $appointment->isScheduled()) {
                $this->reject('appointment', 'Lịch này đã được xử lý.');
            }

            if ($actor->hasRole(Role::Trainer)) {
                $this->ensureActsFor($actor, $member->currentAssignment()->value('trainer_id'), 'appointment');
            }

            $action($appointment, $member, $account->isActive());

            return $appointment;
        }, SubscriptionService::ATTEMPTS);
    }

    private function finish(PtAppointment $appointment, PtAppointmentStatus $status, User $actor, array $extra = []): void
    {
        $appointment->forceFill([...$extra, 'status' => $status, 'closed_by' => $actor->id, 'closed_at' => now()])->save();
    }

    private function ensureActsFor(User $actor, ?int $trainerId, string $field): void
    {
        if ($actor->hasRole(Role::Trainer) && ($trainerId === null || $trainerId !== $actor->trainer?->id)) {
            $this->reject($field, 'Hội viên không còn được phân công cho bạn.');
        }
    }

    private function ensureStarted(PtAppointment $appointment): void
    {
        if (! $appointment->hasStarted()) {
            $this->reject('appointment', 'Buổi tập chưa bắt đầu.');
        }
    }

    /** Lịch phải ở tương lai, trong một ngày và trong giờ mở cửa. */
    private function validateTime(CarbonInterface $startsAt, CarbonInterface $endsAt): void
    {
        if ($startsAt->isPast()) {
            $this->reject('starts_at', 'Giờ bắt đầu phải ở tương lai.');
        }

        if (! $startsAt->isSameDay($endsAt)
            || $startsAt->format('H:i') < config('gym.opens_at')
            || $endsAt->format('H:i') > config('gym.closes_at')) {
            $this->reject('starts_at', sprintf('Buổi tập phải nằm trong giờ mở cửa %s–%s.', config('gym.opens_at'), config('gym.closes_at')));
        }
    }

    /** Huấn luyện viên và hội viên đều không được có lịch PT hoặc lớp khác trùng giờ. */
    private function ensureFree(Member $member, int $trainerId, CarbonInterface $startsAt, CarbonInterface $endsAt): void
    {
        $appointments = fn () => PtAppointment::query()->scheduled()->overlapping($startsAt, $endsAt);
        $classes = fn ($query) => $query->where('status', ClassSessionStatus::Scheduled)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt);

        if ($appointments()->where('trainer_id', $trainerId)->lockForUpdate()->exists()) {
            $this->reject('starts_at', 'Huấn luyện viên đã có lịch PT trùng giờ.');
        }

        if ($classes(ClassSession::query())->where('trainer_id', $trainerId)->lockForUpdate()->exists()) {
            $this->reject('starts_at', 'Huấn luyện viên có lớp học trùng giờ.');
        }

        if ($appointments()->where('member_id', $member->id)->exists()) {
            $this->reject('starts_at', 'Hội viên đã có lịch PT trùng giờ.');
        }

        if ($member->classBookings()->where('status', BookingStatus::Booked)->whereHas('session', $classes)->exists()) {
            $this->reject('starts_at', 'Hội viên đã đặt lớp học trùng giờ.');
        }
    }

    /** Thêm lịch mới không được làm tăng số lịch thiếu buổi. */
    private function ensureSessionLeft(Member $member, PtAppointment $new): void
    {
        $scheduled = $member->ptAppointments()->scheduled()->get();

        if ($this->coverage->uncovered($member, $scheduled->concat([$new]))->count() > $this->coverage->uncovered($member, $scheduled)->count()) {
            $this->reject('starts_at', 'Hội viên không còn buổi PT chưa hẹn trong gói còn hiệu lực vào ngày này.');
        }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
