<?php

namespace App\Services;

/** Công thức lương (docs/07), không đụng database. Tiền là số nguyên đồng. */
class PayrollCalculator
{
    /** Chưa nhập ngày công ($workDays null) thì chưa có lương theo công và thưởng chuyên cần. */
    public function salaryByDays(int $baseSalary, ?int $workDays, int $standardDays): int
    {
        return (int) round($baseSalary * min($workDays ?? 0, $standardDays) / $standardDays);
    }

    /** Có ngày vắng không phép hoặc không có ngày công thì mất thưởng; mỗi ngày muộn giảm một mức. */
    public function attendanceBonus(int $bonus, int $deduction, ?int $workDays, int $lateDays, int $absentDays): int
    {
        if (! $workDays || $absentDays > 0) {
            return 0;
        }

        return max(0, $bonus - $lateDays * $deduction);
    }
}
