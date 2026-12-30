<?php

namespace App\Services;

use App\Enums\PtAppointmentStatus;
use App\Enums\PtScheduleStatus;
use App\Enums\SubscriptionStatus;
use App\Events\PtScheduleRequested;
use App\Events\PtScheduleReviewed;
use App\Models\Member;
use App\Models\PtAppointment;
use App\Models\PtSchedule;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lịch PT cố định: hội viên gửi yêu cầu, Admin duyệt thì sinh các lịch hẹn cho đến khi hết buổi còn
 * lại hoặc hết hạn gói. Ngày trùng giờ được bỏ qua và dồn sang các ngày sau.
 * Mọi thao tác ghi đi qua khóa tài khoản hội viên, cùng khóa với xếp lịch lẻ.
 */
class PtScheduleService
{
    public const DAYS_PER_WEEK = 3;

    /** Ngày bắt đầu áp dụng không xa quá số ngày này. */
    public const MAX_DAYS_AHEAD = 60;

    public function __construct(
        private SubscriptionService $subscriptions,
        private PtAppointmentService $appointments,
        private PtAppointmentCoverage $coverage,
        private ActivityLogger $activity,
    ) {}

    /**
     * Xem trước sẽ xếp được gì, không lưu lại.
     *
     * @return array{count: int, first: ?string, last: ?string, conflicts: list<array{date: string, reason: string}>}
     */
    public function preview(PtSchedule $schedule, User $actor): array
    {
        DB::beginTransaction();

        try {
            $this->subscriptions->lockAccount($schedule->member);

            return $this->fill($schedule, $actor);
        } finally {
            DB::rollBack();
        }
    }

    /** Lịch chưa lưu theo dữ liệu hội viên gửi, với huấn luyện viên đang được phân công. */
    public function draft(Member $member, array $data): PtSchedule
    {
        $trainerId = $member->currentAssignment()->value('trainer_id');

        if ($trainerId === null) {
            $this->reject('weekdays', 'Bạn chưa được phân công huấn luyện viên.');
        }

        $startsAt = Carbon::parse("{$data['starts_on']} {$data['start_time']}");
        $endsAt = $startsAt->copy()->addMinutes((int) $data['duration_minutes']);

        if (! $startsAt->isSameDay($endsAt) || $startsAt->format('H:i') < config('gym.opens_at') || $endsAt->format('H:i') > config('gym.closes_at')) {
            $this->reject('start_time', sprintf('Buổi tập phải nằm trong giờ mở cửa %s–%s.', config('gym.opens_at'), config('gym.closes_at')));
        }

        $weekdays = array_map(intval(...), $data['weekdays']);
        sort($weekdays);

        $schedule = new PtSchedule([
            'member_id' => $member->id,
            'trainer_id' => $trainerId,
            'weekdays' => $weekdays,
            'start_time' => $data['start_time'],
            'duration_minutes' => (int) $data['duration_minutes'],
            'starts_on' => $data['starts_on'],
            'note' => $data['note'] ?? null,
        ]);

        return $schedule->setRelation('member', $member);
    }

    /** @throws ValidationException */
    public function request(Member $member, array $data, User $actor): PtSchedule
    {
        return DB::transaction(function () use ($member, $data, $actor) {
            if (! $this->subscriptions->lockAccount($member)->isActive()) {
                $this->reject('weekdays', 'Tài khoản đã ngừng hoạt động.');
            }

            if ($member->ptSchedules()->where('status', PtScheduleStatus::Pending)->exists()) {
                $this->reject('weekdays', 'Bạn đang có một yêu cầu chờ duyệt. Hãy rút yêu cầu đó trước.');
            }

            $schedule = $this->draft($member, $data);

            if ($this->preview($schedule, $actor)['count'] === 0) {
                $this->reject('weekdays', 'Không xếp được buổi nào: hãy kiểm tra số buổi còn lại hoặc chọn khung giờ khác.');
            }

            $schedule->save();
            $this->activity->record('pt_schedule.requested', $schedule, actor: $actor);
            PtScheduleRequested::dispatch($schedule);

            return $schedule;
        }, SubscriptionService::ATTEMPTS);
    }

    /** @throws ValidationException */
    public function withdraw(PtSchedule $schedule, User $actor): PtSchedule
    {
        return $this->onPending($schedule, function (PtSchedule $schedule) use ($actor) {
            $schedule->forceFill(['status' => PtScheduleStatus::Withdrawn])->save();
            $this->activity->record('pt_schedule.withdrawn', $schedule, actor: $actor);

            return $schedule;
        });
    }

    /** @throws ValidationException */
    public function decline(PtSchedule $schedule, string $reason, User $actor): PtSchedule
    {
        return $this->onPending($schedule, function (PtSchedule $schedule) use ($reason, $actor) {
            $this->review($schedule, PtScheduleStatus::Rejected, $actor, ['reject_reason' => $reason]);
            $this->activity->record('pt_schedule.rejected', $schedule, ['reason' => $reason], $actor);
            PtScheduleReviewed::dispatch($schedule, 0);

            return $schedule;
        });
    }

    /**
     * Duyệt: thay khung cũ và xếp lịch theo tình trạng lúc duyệt.
     *
     * @return array{count: int, first: ?string, last: ?string, conflicts: list<array{date: string, reason: string}>}
     */
    public function approve(PtSchedule $schedule, User $actor): array
    {
        return $this->onPending($schedule, function (PtSchedule $schedule, bool $memberActive) use ($actor) {
            $member = $schedule->member;

            if (! $memberActive) {
                $this->reject('schedule', 'Hội viên đã ngừng hoạt động.');
            }

            if ($member->currentAssignment()->value('trainer_id') !== $schedule->trainer_id) {
                $this->reject('schedule', 'Hội viên không còn được phân công cho huấn luyện viên trong yêu cầu.');
            }

            $result = $this->fill($schedule, $actor);

            if ($result['count'] === 0) {
                $this->reject('schedule', 'Không xếp được buổi nào với khung giờ này.');
            }

            $member->ptSchedules()->where('status', PtScheduleStatus::Approved)->update(['status' => PtScheduleStatus::Replaced]);
            $this->review($schedule, PtScheduleStatus::Approved, $actor);
            $this->activity->record('pt_schedule.approved', $schedule, actor: $actor);
            PtScheduleReviewed::dispatch($schedule, $result['count']);

            return $result;
        });
    }

    /**
     * Hủy các buổi tương lai của khung đang áp dụng rồi xếp theo khung mới.
     * Phải gọi bên trong transaction đã khóa tài khoản hội viên.
     */
    private function fill(PtSchedule $schedule, User $actor): array
    {
        $member = $schedule->member;

        // Cùng khóa với xếp lịch lẻ và lịch lớp.
        if (! Trainer::query()->with('user')->lockForUpdate()->findOrFail($schedule->trainer_id)->user->isActive()) {
            $this->reject('weekdays', 'Huấn luyện viên phụ trách đã ngừng hoạt động.');
        }

        $this->cancelReplaced($schedule, $actor);

        $packages = $member->subscriptions()
            ->where('status', SubscriptionStatus::Active)
            ->withPtBalance()
            ->withPtUsage()
            ->whereDate('end_date', '>=', $schedule->starts_on)
            ->get();
        $free = $packages->sum(fn (Subscription $package) => $package->pt_sessions - $package->ptUsed())
            - $member->ptAppointments()->scheduled()->count();
        $lastDay = $packages->max('end_date');

        $created = [];
        $conflicts = [];

        for ($day = $schedule->starts_on->copy(); $lastDay && $day->lte($lastDay) && count($created) < $free; $day->addDay()) {
            if (! in_array($day->dayOfWeekIso, $schedule->weekdays, true)) {
                continue;
            }

            $startsAt = $day->copy()->setTimeFromTimeString($schedule->start_time);

            if ($startsAt->isPast()) {
                continue;
            }

            $appointment = new PtAppointment([
                'member_id' => $member->id,
                'trainer_id' => $schedule->trainer_id,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->copy()->addMinutes($schedule->duration_minutes),
                'created_by' => $actor->id,
                'pt_schedule_id' => $schedule->id,
            ]);

            if ($reason = $this->appointments->timeConflict($member, $appointment)) {
                $conflicts[] = ['date' => $day->toDateString(), 'reason' => $reason];

                continue;
            }

            try {
                $this->appointments->ensureBookable($member, $appointment);
            } catch (ValidationException) {
                // Không còn gói nào phủ được ngày này.
                continue;
            }

            $appointment->save();
            $created[] = $startsAt->toDateString();
        }

        return [
            'count' => count($created),
            'first' => $created[0] ?? null,
            'last' => $created === [] ? null : $created[count($created) - 1],
            'conflicts' => $conflicts,
        ];
    }

    private function cancelReplaced(PtSchedule $schedule, User $actor): void
    {
        $from = $schedule->starts_on->copy()->startOfDay()->max(now());

        $schedule->member->ptAppointments()
            ->where('status', PtAppointmentStatus::Scheduled)
            ->where('starts_at', '>', $from)
            ->whereHas('schedule', fn ($query) => $query->where('status', PtScheduleStatus::Approved))
            ->lockForUpdate()
            ->get()
            ->each(fn (PtAppointment $appointment) => $this->coverage->cancel($appointment, 'Đổi lịch cố định.', $actor, notify: false));
    }

    private function review(PtSchedule $schedule, PtScheduleStatus $status, User $actor, array $extra = []): void
    {
        $schedule->forceFill([...$extra, 'status' => $status, 'reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
    }

    /** Khóa, đọc lại và chỉ cho xử lý yêu cầu còn chờ, nên mỗi yêu cầu chỉ được xử lý một lần. */
    private function onPending(PtSchedule $schedule, callable $action): mixed
    {
        $member = $schedule->member;

        return DB::transaction(function () use ($schedule, $member, $action) {
            $account = $this->subscriptions->lockAccount($member);
            $schedule = PtSchedule::query()->lockForUpdate()->findOrFail($schedule->id)->setRelation('member', $member);

            if ($schedule->status !== PtScheduleStatus::Pending) {
                $this->reject('schedule', 'Yêu cầu này đã được xử lý.');
            }

            return $action($schedule, $account->isActive());
        }, SubscriptionService::ATTEMPTS);
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
