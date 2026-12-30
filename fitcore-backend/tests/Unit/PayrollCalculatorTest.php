<?php

namespace Tests\Unit;

use App\Services\PayrollCalculator;
use PHPUnit\Framework\TestCase;

class PayrollCalculatorTest extends TestCase
{
    public function test_salary_follows_work_days_and_never_exceeds_the_base_salary(): void
    {
        $calculator = new PayrollCalculator;

        $this->assertSame(6_730_769, $calculator->salaryByDays(7_000_000, 25, 26));
        $this->assertSame(7_000_000, $calculator->salaryByDays(7_000_000, 27, 26));
        $this->assertSame(7_000_000, $calculator->salaryByDays(7_000_000, 24, 24));
        $this->assertSame(0, $calculator->salaryByDays(7_000_000, 0, 26));
        $this->assertSame(0, $calculator->salaryByDays(7_000_000, null, 26));
    }

    public function test_attendance_bonus_drops_per_late_day_and_is_lost_on_absence(): void
    {
        $bonus = fn (?int $work, int $late, int $absent) => (new PayrollCalculator)->attendanceBonus(300_000, 50_000, $work, $late, $absent);

        $this->assertSame(300_000, $bonus(26, 0, 0));
        $this->assertSame(250_000, $bonus(25, 1, 0));
        $this->assertSame(0, $bonus(26, 6, 0));
        $this->assertSame(0, $bonus(26, 9, 0));
        $this->assertSame(0, $bonus(25, 0, 1));
        $this->assertSame(0, $bonus(0, 0, 0));
        $this->assertSame(0, $bonus(null, 0, 0));
    }
}
