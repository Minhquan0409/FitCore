<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Trainer;
use App\Models\TrainerAttendance;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DemoTimesheetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-30 08:00:00'));
        $this->admin = User::factory()->admin()->create();
        Trainer::factory()->count(2)->create();
    }

    public function test_it_fills_working_days_up_to_today_and_removes_only_its_own_cells(): void
    {
        $manual = TrainerAttendance::create([
            'trainer_id' => Trainer::value('id'), 'work_date' => '2026-06-01', 'status' => 'absent', 'recorded_by' => $this->admin->id,
        ]);

        $this->artisan('demo:timesheet', ['--from' => '2026-06'])->assertSuccessful();
        $this->artisan('demo:timesheet', ['--from' => '2026-06'])->assertSuccessful();

        // Từ 01/06 đến 30/12 có 183 ngày thứ Hai đến thứ Bảy.
        $this->assertSame(366, TrainerAttendance::count());
        $this->assertSame('absent', $manual->fresh()->status->value);
        $this->assertSame(0, TrainerAttendance::where('work_date', '>', '2026-12-30')->count());
        $this->assertSame(0, TrainerAttendance::all()->filter(fn (TrainerAttendance $item) => $item->work_date->isSunday())->count());
        $this->assertSame(2, TrainerAttendance::where('work_date', '2026-09-02')->where('status', 'paid_leave')->count());
        $this->assertSame(0, TrainerAttendance::where('status', 'late')->where('check_in', '<=', '08:15')->count());

        $this->artisan('demo:timesheet', ['--remove' => true])->assertSuccessful();

        $this->assertSame(1, TrainerAttendance::count());
        $this->assertDatabaseMissing('settings', ['key' => 'demo.timesheet']);
    }

    public function test_it_leaves_payroll_demo_months_and_approved_months_alone(): void
    {
        Setting::create(['key' => 'demo.payroll.2026-11', 'value' => '{"classes":[],"attendances":[]}']);
        $this->artisan('demo:timesheet', ['--from' => '2026-10', '--to' => '2026-11'])->assertSuccessful();

        $this->assertSame(54, TrainerAttendance::count());

        $payrolls = app(PayrollService::class);
        $payroll = $payrolls->create('2026-10', 27, $this->admin);
        $payrolls->approve($payroll, $payrolls->sheet($payroll)['rows']->sum('total'), $this->admin);
        $this->artisan('demo:timesheet', ['--remove' => true])->assertSuccessful();

        $this->assertSame(54, TrainerAttendance::count());
    }

    public function test_it_refuses_a_range_past_this_month(): void
    {
        $this->artisan('demo:timesheet', ['--from' => '2026-12', '--to' => '2027-01'])->assertFailed();
        $this->assertSame(0, TrainerAttendance::count());
    }
}
