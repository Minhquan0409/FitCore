<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\PtAppointmentStatus;
use App\Enums\Role;
use App\Events\PtAbsenceReported;
use App\Events\PtAppointmentScheduled;
use App\Events\PtTrainerSubstituted;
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
 * Vòng đời lịch hẹn PT: scheduled → completed | absent | cancelled. "Hoàn thành" và "vắng mặt"
 * (gồm báo nghỉ trễ) đều trừ buổi; hủy và báo nghỉ sớm không trừ, báo nghỉ sớm thì được dạy bù.
 * Thứ tự khóa: tài khoản hội viên → huấn luyện viên → lịch.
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
    public function schedule(Member $member, User $actor, CarbonInterface $startsAt, int $minutes, ?string $note = null, ?int $makeupOfId = null): PtAppointment
    {
        $endsAt = $startsAt->copy()->addMinutes($minutes);

        return DB::transaction(function () use ($member, $actor, $startsAt, $endsAt, $note, $makeupOfId) {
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

            if ($makeupOfId !== null && ! $member->ptAppointments()->needsMakeup()->whereKey($makeupOfId)->lockForUpdate()->exists()) {
                $this->reject('member_id', 'Buổi cần dạy bù không còn hợp lệ.');
            }

            $appointment = new PtAppointment([
                'makeup_of_id' => $makeupOfId,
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

    /** Lý do trùng giờ của lịch chưa lưu, null nếu không trùng. Cùng điều kiện khóa như ensureBookable. */
    public function timeConflict(Member $member, PtAppointment $appointment): ?string
    {
        try {
            $this->ensureFree($member, $appointment->trainer_id, $appointment->starts_at, $appointment->ends_at);
        } catch (ValidationException $exception) {
            return collect($exception->errors())->flatten()->first();
        }

        return null;
    }

    /**
     * Vắng không báo trước: trừ một buổi.
     *
     * @throws ValidationException
     */
    public function markAbsent(PtAppointment $appointment, User $actor): PtAppointment
    {
        return $this->close($appointment, $actor, function (PtAppointment $appointment, Member $member) use ($actor) {
            $this->ensureStarted($appointment);
            $this->finish($appointment, PtAppointmentStatus::Absent, $actor, $this->deductMissed($appointment, $member, $actor));
            $this->activity->record('pt_appointment.absent', $appointment, actor: $actor);
        });
    }

    /**
     * Hội viên báo nghỉ trước giờ tập. Còn nhiều hơn mốc quy định: hủy, không trừ, chờ xếp buổi bù.
     * Từ mốc đó trở xuống: tính là vắng và trừ buổi.
     *
     * @throws ValidationException
     */
    public function reportAbsence(PtAppointment $appointment, User $actor): PtAppointment
    {
        return $this->close($appointment, $actor, function (PtAppointment $appointment, Member $member) use ($actor) {
            if ($appointment->hasStarted()) {
                $this->reject('appointment', 'Buổi tập đã bắt đầu, không báo nghỉ được nữa.');
            }

            $late = $appointment->isLateToReport();
            $appointment->forceFill(['member_reported_at' => now()]);

            if ($late) {
                $this->finish($appointment, PtAppointmentStatus::Absent, $actor, $this->deductMissed($appointment, $member, $actor));
            } else {
                $this->finish($appointment, PtAppointmentStatus::Cancelled, $actor, ['cancel_reason' => 'Hội viên báo nghỉ']);
            }

            $this->activity->record('pt_appointment.absence_reported', $appointment, ['reason' => $late ? 'Báo trễ' : 'Báo sớm'], $actor);

            PtAbsenceReported::dispatch($appointment);
        });
    }

    /** Buổi vắng vẫn trừ vào gói; gói không còn buổi (đã hủy, tạm ngưng) thì chỉ ghi vắng. */
    private function deductMissed(PtAppointment $appointment, Member $member, User $actor): array
    {
        if (! $this->sessions->packageFor($member, $appointment->starts_at)) {
            return [];
        }

        $record = $this->sessions->deduct(
            $member,
            $actor,
            "appointment:{$appointment->id}",
            $appointment->starts_at,
            $appointment->trainer_id,
            $appointment->note,
        );

        return ['pt_session_record_id' => $record->id];
    }

    /** @throws ValidationException */
    public function cancel(PtAppointment $appointment, string $reason, User $actor): PtAppointment
    {
        return $this->close($appointment, $actor, fn (PtAppointment $appointment) => $this->coverage->cancel($appointment, $reason, $actor));
    }

    /**
     * Đổi người dạy một buổi còn chờ. Chọn lại huấn luyện viên chính thì buổi hết là dạy thay.
     * Hoa hồng tính cho người dạy. Thứ tự khóa như khi xếp lịch: tài khoản → huấn luyện viên → lịch.
     *
     * @throws ValidationException
     */
    public function substitute(PtAppointment $appointment, Trainer $trainer, string $reason, User $actor): PtAppointment
    {
        $member = $appointment->member;

        return DB::transaction(function () use ($appointment, $member, $trainer, $reason, $actor) {
            $this->subscriptions->lockAccount($member);
            $trainer = Trainer::query()->with('user')->lockForUpdate()->findOrFail($trainer->id);
            $appointment = PtAppointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if (! $appointment->isScheduled()) {
                $this->reject('trainer_id', 'Lịch này đã được xử lý.');
            }

            if ($appointment->trainer_id === $trainer->id) {
                $this->reject('trainer_id', 'Huấn luyện viên này đang dạy buổi đó.');
            }

            if (! $trainer->user->isActive()) {
                $this->reject('trainer_id', 'Huấn luyện viên đã ngừng hoạt động.');
            }

            $this->ensureTrainerFree($trainer->id, $appointment->starts_at, $appointment->ends_at, 'trainer_id');

            $previous = $appointment->trainer_id;
            $original = $appointment->original_trainer_id ?? $previous;
            $substituted = $original !== $trainer->id;
            $appointment->forceFill([
                'trainer_id' => $trainer->id,
                'original_trainer_id' => $substituted ? $original : null,
                // Trả buổi về huấn luyện viên chính thì lý do chỉ còn trong nhật ký.
                'substitute_reason' => $substituted ? $reason : null,
            ])->save();

            $this->activity->record('pt_appointment.substituted', $appointment, ['before' => ['trainer_id' => $previous], 'after' => ['trainer_id' => $trainer->id], 'reason' => $reason], $actor);
            PtTrainerSubstituted::dispatch($appointment, $previous, $original);

            return $appointment;
        }, SubscriptionService::ATTEMPTS);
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
                // Người dạy thay không được phân công hội viên, chỉ được phân đúng buổi này.
                $this->ensureActsFor($actor, $appointment->isSubstituted() ? $appointment->trainer_id : $member->currentAssignment()->value('trainer_id'), 'appointment');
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
        $classes = $this->overlappingClasses($startsAt, $endsAt);

        $this->ensureTrainerFree($trainerId, $startsAt, $endsAt);

        if ($appointments()->where('member_id', $member->id)->exists()) {
            $this->reject('starts_at', 'Hội viên đã có lịch PT trùng giờ.');
        }

        if ($member->classBookings()->where('status', BookingStatus::Booked)->whereHas('session', $classes)->exists()) {
            $this->reject('starts_at', 'Hội viên đã đặt lớp học trùng giờ.');
        }
    }

    private function ensureTrainerFree(int $trainerId, CarbonInterface $startsAt, CarbonInterface $endsAt, string $field = 'starts_at'): void
    {
        if (PtAppointment::query()->scheduled()->overlapping($startsAt, $endsAt)->where('trainer_id', $trainerId)->lockForUpdate()->exists()) {
            $this->reject($field, 'Huấn luyện viên đã có lịch PT trùng giờ.');
        }

        if ($this->overlappingClasses($startsAt, $endsAt)(ClassSession::query())->where('trainer_id', $trainerId)->lockForUpdate()->exists()) {
            $this->reject($field, 'Huấn luyện viên có lớp học trùng giờ.');
        }
    }

    /** Điều kiện "lớp còn mở và giao với khoảng giờ này". */
    private function overlappingClasses(CarbonInterface $startsAt, CarbonInterface $endsAt): Closure
    {
        return fn ($query) => $query->where('status', ClassSessionStatus::Scheduled)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt);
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
