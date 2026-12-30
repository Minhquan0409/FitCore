<?php

namespace App\Console\Commands\Concerns;

use App\Enums\AccountStatus;
use App\Enums\TrainerAttendanceStatus;
use App\Models\Trainer;
use App\Models\TrainerAttendance;
use App\Models\User;
use Illuminate\Support\Collection;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Bộ sinh chấm công demo dùng chung cho demo:payroll và demo:timesheet. */
trait SeedsDemoAttendance
{
    /** Ngày lễ trong tuần (tháng-ngày) của khoảng demo: cả phòng được nghỉ có lương. */
    private const HOLIDAYS = ['09-02'];

    /**
     * Chấm các ngày đã cho cho huấn luyện viên đang hoạt động, giữ nguyên ô đã chấm. Cùng một tháng
     * luôn sinh ra cùng một kết quả.
     *
     * @param  Collection<int, string>  $dates  dạng Y-m-d, cùng một tháng
     * @param  bool  $leaveOneBlank  chừa ngày cuối của người cuối để thử thao tác chấm
     * @return list<int>
     */
    private function seedAttendance(Collection $dates, string $month, User $admin, bool $leaveOneBlank = false): array
    {
        $trainers = Trainer::query()
            ->whereHas('user', fn ($query) => $query->where('status', AccountStatus::Active))
            ->orderBy('trainer_code')
            ->get();
        $random = new Randomizer(new Mt19937(crc32("payroll:work:{$month}")));
        $ids = [];

        foreach ($trainers as $trainer) {
            $marked = TrainerAttendance::query()->where('trainer_id', $trainer->id)->whereIn('work_date', $dates)->get()
                ->map(fn (TrainerAttendance $item) => $item->work_date->toDateString());

            foreach ($dates->diff($marked) as $date) {
                if ($leaveOneBlank && $trainer->is($trainers->last()) && $date === $dates->last()) {
                    continue;
                }

                $pick = $random->getInt(1, 1000);
                $status = match (true) {
                    in_array(substr($date, 5), self::HOLIDAYS, true) => TrainerAttendanceStatus::PaidLeave,
                    $pick <= 70 => TrainerAttendanceStatus::Late,
                    $pick <= 100 => TrainerAttendanceStatus::PaidLeave,
                    $pick <= 108 => TrainerAttendanceStatus::Absent,
                    $pick <= 116 => TrainerAttendanceStatus::UnpaidLeave,
                    default => TrainerAttendanceStatus::Present,
                };
                // Giờ vào khớp với tình trạng: đúng giờ 07:40–08:15, muộn 08:16–08:45.
                $minute = match ($status) {
                    TrainerAttendanceStatus::Present => $random->getInt(460, 495),
                    TrainerAttendanceStatus::Late => $random->getInt(496, 525),
                    default => null,
                };

                $ids[] = TrainerAttendance::create([
                    'trainer_id' => $trainer->id,
                    'work_date' => $date,
                    'status' => $status,
                    'check_in' => $minute === null ? null : sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60),
                    'recorded_by' => $admin->id,
                ])->id;
            }
        }

        return $ids;
    }
}
