<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\PayrollStatus;
use App\Enums\TrainerAttendanceStatus;
use App\Models\ClassSession;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\PtSessionRecord;
use App\Models\Trainer;
use App\Models\TrainerAttendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bảng lương tháng của huấn luyện viên. Bảng nháp tính lại từ dữ liệu gốc mỗi lần xem; khi duyệt mới
 * ghi các khoản và đánh dấu buổi đã trả, nên một buổi không bao giờ được trả hai lần.
 *
 * Kỳ nhận thêm buổi ghi muộn của các kỳ trước đã duyệt, và trừ lại buổi đã trả nhưng sau đó bị hoàn.
 */
class PayrollService
{
    /** Các cột tiền và số đếm được chốt khi duyệt. */
    private const AMOUNTS = [
        'work_days', 'late_days', 'absent_days', 'base_salary', 'salary_by_days', 'allowance', 'pt_count', 'pt_amount', 'class_count', 'teaching_amount',
        'on_time_count', 'on_time_amount', 'attendance_bonus', 'deduction_amount', 'total',
    ];

    public function __construct(
        private PayrollCalculator $calculator,
        private PayrollSettings $settings,
        private ActivityLogger $activity,
        private TrainerAttendanceService $attendances,
    ) {}

    public function create(string $month, int $standardDays, User $actor): Payroll
    {
        return DB::transaction(function () use ($month, $standardDays, $actor) {
            $payroll = Payroll::create([
                'month' => $month,
                'standard_days' => $standardDays,
                'status' => PayrollStatus::Draft,
                'created_by' => $actor->id,
            ]);
            $this->activity->record('payroll.created', $payroll, actor: $actor);

            return $payroll;
        });
    }

    /** @throws ValidationException */
    public function updateStandardDays(Payroll $payroll, int $standardDays, User $actor): Payroll
    {
        return $this->onDraft($payroll, function (Payroll $payroll) use ($standardDays, $actor) {
            $payroll->standard_days = $standardDays;

            if ($changes = $this->activity->diff($payroll, ['standard_days'])) {
                $payroll->save();
                $this->activity->record('payroll.updated', $payroll, $changes, $actor);
            }

            return $payroll;
        });
    }

    /**
     * Mỗi dòng là lương một huấn luyện viên. Bảng đã duyệt đọc số đã chốt.
     *
     * @return array{rows: Collection<int, array>, warnings: list<string>}
     */
    public function sheet(Payroll $payroll): array
    {
        if (! $payroll->isDraft()) {
            $rows = $payroll->items()->with('trainer.user')->get()
                ->map(fn (PayrollItem $item) => $this->storedRow($item))
                ->sortBy('trainer_code')
                ->values();

            return ['rows' => $rows, 'warnings' => []];
        }

        $pending = $this->pending($payroll);
        $rows = $this->rows($payroll, $pending);

        return ['rows' => $rows, 'warnings' => $this->warnings($rows, $pending)];
    }

    /**
     * Duyệt và khóa. $expectedTotal là tổng Admin đang nhìn thấy: dữ liệu đổi sau lúc đó thì không duyệt.
     *
     * @throws ValidationException
     */
    public function approve(Payroll $payroll, int $expectedTotal, User $actor): Payroll
    {
        return $this->onDraft($payroll, function (Payroll $payroll) use ($expectedTotal, $actor) {
            if (! $payroll->endsAt()->isPast()) {
                $this->reject('payroll', 'Chỉ duyệt được khi tháng đã kết thúc.');
            }

            $pending = $this->pending($payroll, lock: true);
            $rows = $this->rows($payroll, $pending);

            if ($rows->isEmpty()) {
                $this->reject('payroll', 'Kỳ này không có huấn luyện viên nào.');
            }

            if ($rows->contains(fn (array $row) => $row['missing_days'] > 0)) {
                $this->reject('payroll', 'Còn ngày chưa chấm công.');
            }

            if ($classes = $this->classesWithoutRate($pending)) {
                $this->reject('payroll', "Chưa đặt đơn giá cho bộ môn: {$classes}.");
            }

            if ($rows->sum('total') !== $expectedTotal) {
                $this->reject('payroll', 'Số liệu đã thay đổi, hãy tải lại bảng lương và kiểm tra trước khi duyệt.');
            }

            $payroll->items()->delete();

            foreach ($rows as $row) {
                $payroll->items()->create(['trainer_id' => $row['trainer_id'], ...array_intersect_key($row, array_flip(self::AMOUNTS))]);
            }

            // Buổi PT chưa gắn huấn luyện viên không được trả nên không đánh dấu.
            PtSessionRecord::query()->whereKey($pending['pt']->whereNotNull('trainer_id')->modelKeys())->update(['payroll_id' => $payroll->id]);
            ClassSession::query()->whereKey($pending['classes']->modelKeys())->update(['payroll_id' => $payroll->id]);
            PtSessionRecord::query()->whereKey($pending['deductions']->modelKeys())->update(['deducted_payroll_id' => $payroll->id]);

            $payroll->forceFill(['status' => PayrollStatus::Approved, 'approved_by' => $actor->id, 'approved_at' => now()])->save();
            $this->activity->record('payroll.approved', $payroll, actor: $actor);

            return $payroll;
        });
    }

    /**
     * Các buổi làm nên lương của một người trong kỳ.
     *
     * @return array{pt_sessions: list<array>, class_sessions: list<array>, deductions: list<array>}
     */
    public function lines(Payroll $payroll, Trainer $trainer): array
    {
        if ($payroll->isDraft()) {
            $pending = $this->pending($payroll);
            [$pt, $classes, $deductions] = array_map(
                fn (Collection $items) => $items->where('trainer_id', $trainer->id),
                [$pending['pt'], $pending['classes'], $pending['deductions']],
            );
        } else {
            $pt = PtSessionRecord::query()->where('payroll_id', $payroll->id)->where('trainer_id', $trainer->id)->get();
            $classes = ClassSession::query()->where('payroll_id', $payroll->id)->where('trainer_id', $trainer->id)->get();
            $deductions = PtSessionRecord::query()->where('deducted_payroll_id', $payroll->id)->where('trainer_id', $trainer->id)->get();
        }

        $pt = $pt->values()->toBase();
        $deductions = $deductions->values()->toBase();
        $this->loadMembers($pt->concat($deductions));
        $classes = ClassSession::query()->with('gymClass')->whereKey($classes->pluck('id'))->orderBy('starts_at')->get();
        $record = fn (PtSessionRecord $item) => [
            'id' => $item->id,
            'at' => $item->performed_at->toIso8601String(),
            'member' => $item->member->user->name,
            'plan_name' => $item->subscription->plan_name,
            'amount' => (int) $item->commission_amount,
            'missed' => $item->isMissed(),
        ];

        return [
            'pt_sessions' => $pt->sortBy('performed_at')->map($record)->values()->all(),
            'class_sessions' => $classes->map(fn (ClassSession $session) => [
                'id' => $session->id,
                'at' => $session->starts_at->toIso8601String(),
                'name' => $session->gymClass->name,
                'teaching_fee' => (int) $session->teaching_fee,
                'on_time_bonus' => $session->trainer_late ? 0 : (int) $session->on_time_bonus,
                'late' => $session->trainer_late,
            ])->all(),
            'deductions' => $deductions->sortBy('performed_at')
                ->map(fn (PtSessionRecord $item) => [...$record($item), 'reason' => $item->void_reason])
                ->values()->all(),
        ];
    }

    /**
     * Buổi chưa được trả thuộc kỳ này và chấm công của tháng.
     *
     * @return array{pt: EloquentCollection, classes: EloquentCollection, deductions: EloquentCollection}
     */
    private function pending(Payroll $payroll, bool $lock = false): array
    {
        $closed = Payroll::query()->where('status', PayrollStatus::Approved)->where('month', '<', $payroll->month)->get();
        $periods = $closed->concat([$payroll]);
        $inPeriods = fn (string $column) => fn (Builder $query) => $periods->each(
            fn (Payroll $period) => $query->orWhereBetween($column, [$period->startsAt(), $period->endsAt()]),
        );

        return [
            'attendance' => TrainerAttendance::query()
                ->whereBetween('work_date', [$payroll->startsAt()->toDateString(), $payroll->endsAt()->toDateString()])
                ->when($lock, fn (Builder $query) => $query->lockForUpdate())
                ->get(),
            'pt' => PtSessionRecord::query()
                ->whereNull('voided_at')
                ->whereNull('payroll_id')
                ->where($inPeriods('performed_at'))
                ->when($lock, fn (Builder $query) => $query->lockForUpdate())
                ->get(),
            'classes' => ClassSession::query()
                ->with('gymClass')
                ->where('status', ClassSessionStatus::Scheduled)
                ->whereNull('payroll_id')
                ->whereNull('pay_excluded_reason')
                ->where('ends_at', '<=', now())
                ->where($inPeriods('ends_at'))
                ->when($lock, fn (Builder $query) => $query->lockForUpdate())
                ->get(),
            'deductions' => PtSessionRecord::query()
                ->whereNotNull('voided_at')
                ->whereNull('deducted_payroll_id')
                ->whereNotNull('trainer_id')
                ->whereIn('payroll_id', $closed->modelKeys())
                ->when($lock, fn (Builder $query) => $query->lockForUpdate())
                ->get(),
        ];
    }

    /** @return Collection<int, array> */
    private function rows(Payroll $payroll, array $pending): Collection
    {
        $attendance = $pending['attendance']->groupBy('trainer_id');
        $required = $this->attendances->workingDays($payroll->startsAt());
        $pt = $pending['pt']->whereNotNull('trainer_id')->groupBy('trainer_id');
        $classes = $pending['classes']->groupBy('trainer_id');
        $deductions = $pending['deductions']->groupBy('trainer_id');
        $settings = $this->settings->all();

        // Người đang làm việc trong kỳ, cùng người đã nghỉ nhưng còn buổi chưa trả.
        $ids = Trainer::query()
            ->whereHas('user', fn ($query) => $query->where('status', AccountStatus::Active)->where('created_at', '<=', $payroll->endsAt()))
            ->pluck('id')
            ->concat($pt->keys())->concat($classes->keys())->concat($deductions->keys())->concat($attendance->keys())
            ->unique();

        return Trainer::query()->with('user')->whereKey($ids)->orderBy('trainer_code')->get()
            ->map(function (Trainer $trainer) use ($payroll, $attendance, $required, $pt, $classes, $deductions, $settings) {
                $days = $attendance->get($trainer->id, collect());
                $workDays = $days->isEmpty() ? null : $days->filter(fn (TrainerAttendance $day) => $day->status->countsAsWorked())->count();
                $lateDays = $days->where('status', TrainerAttendanceStatus::Late)->count();
                $absentDays = $days->where('status', TrainerAttendanceStatus::Absent)->count();
                // Người đang làm việc phải được chấm đủ các ngày trong tuần; người đã nghỉ thì không bắt buộc.
                $missingDays = $trainer->user->isActive()
                    ? $required->diff($days->map(fn (TrainerAttendance $day) => $day->work_date->toDateString()))->count()
                    : 0;
                $sessions = $pt->get($trainer->id, collect());
                $taught = $classes->get($trainer->id, collect());
                $onTime = $taught->where('trainer_late', false);
                $amounts = [
                    'base_salary' => $settings['base_salary'],
                    'salary_by_days' => $this->calculator->salaryByDays($settings['base_salary'], $workDays, $payroll->standard_days),
                    // Phụ cấp cố định, nhưng cả tháng không có ngày công thì không có.
                    'allowance' => $workDays ? $settings['allowance'] : 0,
                    'pt_count' => $sessions->count(),
                    'pt_amount' => (int) $sessions->sum('commission_amount'),
                    'class_count' => $taught->count(),
                    'teaching_amount' => (int) $taught->sum('teaching_fee'),
                    'on_time_count' => $onTime->count(),
                    'on_time_amount' => (int) $onTime->sum('on_time_bonus'),
                    'attendance_bonus' => $this->calculator->attendanceBonus($settings['attendance_bonus'], $settings['late_deduction'], $workDays, $lateDays, $absentDays),
                    'deduction_amount' => (int) $deductions->get($trainer->id, collect())->sum('commission_amount'),
                ];
                $amounts['total'] = $amounts['salary_by_days'] + $amounts['allowance'] + $amounts['pt_amount']
                    + $amounts['teaching_amount'] + $amounts['on_time_amount'] + $amounts['attendance_bonus'] - $amounts['deduction_amount'];

                return [
                    ...$this->identity($trainer),
                    'work_days' => $workDays,
                    'late_days' => $lateDays,
                    'absent_days' => $absentDays,
                    'missing_days' => $missingDays,
                    ...$amounts,
                ];
            });
    }

    /** Dòng lương đã chốt, cùng dạng với dòng tính trực tiếp. */
    public function storedRow(PayrollItem $item): array
    {
        return [
            ...$this->identity($item->trainer),
            'missing_days' => 0,
            ...collect(self::AMOUNTS)->mapWithKeys(fn (string $column) => [$column => (int) $item->{$column}])->all(),
        ];
    }

    private function identity(Trainer $trainer): array
    {
        return ['trainer_id' => $trainer->id, 'trainer_code' => $trainer->trainer_code, 'name' => $trainer->user->name];
    }

    /** @return list<string> */
    private function warnings(Collection $rows, array $pending): array
    {
        $warnings = [];
        $missing = $rows->where('missing_days', '>', 0)->count();

        if ($missing > 0) {
            $warnings[] = "{$missing} huấn luyện viên còn ngày chưa chấm công.";
        }

        if ($unassigned = $pending['pt']->whereNull('trainer_id')->count()) {
            $warnings[] = "{$unassigned} buổi PT chưa gắn huấn luyện viên nên không được trả cho ai.";
        }

        if ($classes = $this->classesWithoutRate($pending)) {
            $warnings[] = "Chưa đặt đơn giá cho bộ môn: {$classes}.";
        }

        return $warnings;
    }

    private function classesWithoutRate(array $pending): string
    {
        return $pending['classes']
            ->filter(fn (ClassSession $session) => $session->teaching_fee === null || $session->on_time_bonus === null)
            ->map(fn (ClassSession $session) => $session->gymClass->name)
            ->unique()
            ->implode(', ');
    }

    /** @param  Collection<int, PtSessionRecord>  $records */
    private function loadMembers(Collection $records): void
    {
        (new EloquentCollection($records->all()))->load('member.user', 'subscription', 'appointment');
    }

    /** Khóa bảng lương rồi mới kiểm tra, để không sửa được bảng vừa bị người khác duyệt. */
    private function onDraft(Payroll $payroll, callable $action): mixed
    {
        return DB::transaction(function () use ($payroll, $action) {
            $payroll = Payroll::query()->lockForUpdate()->findOrFail($payroll->id);

            if (! $payroll->isDraft()) {
                $this->reject('payroll', 'Bảng lương đã duyệt, không sửa được.');
            }

            return $action($payroll);
        }, SubscriptionService::ATTEMPTS);
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
