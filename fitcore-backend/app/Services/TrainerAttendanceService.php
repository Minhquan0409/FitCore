<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\PayrollStatus;
use App\Enums\TrainerAttendanceStatus;
use App\Models\Payroll;
use App\Models\Trainer;
use App\Models\TrainerAttendance;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Chấm công huấn luyện viên theo ngày. Tháng đã duyệt lương thì khóa. Ngày làm việc bắt buộc chấm là
 * thứ Hai đến thứ Bảy; Chủ nhật chấm khi có đi làm.
 */
class TrainerAttendanceService
{
    public function __construct(private ActivityLogger $activity) {}

    /** @return Collection<int, string> các ngày thứ Hai đến thứ Bảy của tháng, dạng Y-m-d */
    public function workingDays(CarbonInterface $month): Collection
    {
        return $this->days($month)->reject(fn (CarbonInterface $day) => $day->isSunday())
            ->map(fn (CarbonInterface $day) => $day->toDateString())
            ->values();
    }

    /** Lưới huấn luyện viên × ngày của một tháng. */
    public function grid(CarbonInterface $month): array
    {
        $records = TrainerAttendance::query()
            ->whereBetween('work_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->get()
            ->groupBy('trainer_id');
        $required = $this->workingDays($month)->filter(fn (string $date) => $date <= today()->toDateString());

        return [
            'month' => $month->format('Y-m'),
            'locked' => $this->isLocked($month),
            'late_after' => config('payroll.late_after'),
            'days' => $this->days($month)->map(fn (CarbonInterface $day) => [
                'date' => $day->toDateString(),
                'day' => $day->day,
                'sunday' => $day->isSunday(),
                'future' => $day->isAfter(today()),
            ])->all(),
            'statuses' => array_map(fn (TrainerAttendanceStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
                'color' => $status->color(),
                'symbol' => $status->symbol(),
            ], TrainerAttendanceStatus::cases()),
            'trainers' => $this->trainers($records->keys())->map(function (Trainer $trainer) use ($records, $required) {
                $own = $records->get($trainer->id, collect())->keyBy(fn (TrainerAttendance $item) => $item->work_date->toDateString());

                return [
                    'id' => $trainer->id,
                    'trainer_code' => $trainer->trainer_code,
                    'name' => $trainer->user->name,
                    'records' => (object) $own->map(fn (TrainerAttendance $item) => [
                        'status' => $item->status->value,
                        'check_in' => $item->check_in ? substr($item->check_in, 0, 5) : null,
                        'note' => $item->note,
                    ])->all(),
                    'work_days' => $own->filter(fn (TrainerAttendance $item) => $item->status->countsAsWorked())->count(),
                    'late_days' => $own->where('status', TrainerAttendanceStatus::Late)->count(),
                    'absent_days' => $own->where('status', TrainerAttendanceStatus::Absent)->count(),
                    'missing_days' => $required->diff($own->keys())->count(),
                ];
            })->all(),
        ];
    }

    /**
     * Chấm hoặc sửa một ô; $status null là xóa. Có giờ vào thì đúng giờ hay muộn do giờ vào quyết định.
     *
     * @param  array{status: ?string, check_in: ?string, note: ?string}  $data
     *
     * @throws ValidationException
     */
    public function save(Trainer $trainer, CarbonInterface $date, array $data, User $actor): void
    {
        DB::transaction(function () use ($trainer, $date, $data, $actor) {
            $this->ensureOpen($date);

            $record = TrainerAttendance::query()->where('trainer_id', $trainer->id)->where('work_date', $date->toDateString())->lockForUpdate()->first();
            $before = $record?->status->value;
            $status = $data['status'] ? TrainerAttendanceStatus::from($data['status']) : null;
            $checkIn = null;

            if ($status === TrainerAttendanceStatus::Present || $status === TrainerAttendanceStatus::Late) {
                $checkIn = $data['check_in'];
                $status = match (true) {
                    $checkIn === null => $status,
                    $checkIn > config('payroll.late_after') => TrainerAttendanceStatus::Late,
                    default => TrainerAttendanceStatus::Present,
                };
            }

            if ($status === null) {
                $record?->delete();
            } else {
                $record ??= new TrainerAttendance(['trainer_id' => $trainer->id, 'work_date' => $date->toDateString()]);
                $record->fill(['status' => $status, 'check_in' => $checkIn, 'note' => $data['note'], 'recorded_by' => $actor->id])->save();
            }

            if ($before !== $status?->value) {
                $this->activity->record('trainer_attendance.saved', $trainer, [
                    'before' => ['work_status' => $before],
                    'after' => ['work_status' => $status?->value, 'work_date' => $date->toDateString()],
                ], $actor);
            }
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Chấm "đúng giờ" cho mọi người chưa được chấm trong ngày; ô đã chấm giữ nguyên.
     *
     * @throws ValidationException
     */
    public function markDayPresent(CarbonInterface $date, User $actor): int
    {
        return DB::transaction(function () use ($date, $actor) {
            $this->ensureOpen($date);

            $marked = TrainerAttendance::query()->where('work_date', $date->toDateString())->lockForUpdate()->pluck('trainer_id');
            $missing = $this->trainers(collect())->whereNotIn('id', $marked);

            foreach ($missing as $trainer) {
                TrainerAttendance::create([
                    'trainer_id' => $trainer->id,
                    'work_date' => $date->toDateString(),
                    'status' => TrainerAttendanceStatus::Present,
                    'recorded_by' => $actor->id,
                ]);
            }

            if ($missing->isNotEmpty()) {
                $this->activity->record('trainer_attendance.day_marked', changes: [
                    'after' => ['work_date' => $date->toDateString(), 'marked' => $missing->count()],
                ], actor: $actor);
            }

            return $missing->count();
        }, SubscriptionService::ATTEMPTS);
    }

    /** Huấn luyện viên đang hoạt động, cùng người đã nghỉ nhưng có chấm công trong tháng. */
    private function trainers(Collection $withRecords): Collection
    {
        return Trainer::query()
            ->with('user')
            ->where(fn (Builder $query) => $query
                ->whereHas('user', fn (Builder $user) => $user->where('status', AccountStatus::Active))
                ->orWhereKey($withRecords->all()))
            ->orderBy('trainer_code')
            ->get();
    }

    /** @return Collection<int, CarbonInterface> */
    private function days(CarbonInterface $month): Collection
    {
        return collect(range(0, $month->daysInMonth - 1))->map(fn (int $offset) => $month->copy()->startOfMonth()->addDays($offset));
    }

    private function isLocked(CarbonInterface $date): bool
    {
        return Payroll::query()->where('month', $date->format('Y-m'))->where('status', PayrollStatus::Approved)->exists();
    }

    /** Khóa bảng lương của tháng (nếu có) để không chấm chen vào lúc đang duyệt. */
    private function ensureOpen(CarbonInterface $date): void
    {
        if ($date->isAfter(today())) {
            $this->reject('date', 'Chưa chấm công được cho ngày chưa tới.');
        }

        $payroll = Payroll::query()->where('month', $date->format('Y-m'))->lockForUpdate()->first();

        if ($payroll && ! $payroll->isDraft()) {
            $this->reject('date', 'Lương tháng này đã duyệt nên không sửa được chấm công.');
        }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
