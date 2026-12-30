<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payroll;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\User;
use App\Services\PayrollService;
use App\Services\TrainerAssignmentService;
use App\Services\TrainerAttendanceService;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DemoPayrollTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fills_last_month_and_can_be_removed_completely_even_after_approval(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));
        $this->seed(PlanCatalogSeeder::class);

        $admin = User::factory()->admin()->create();
        $trainers = Trainer::factory()->count(2)->create();
        $member = Member::factory()->create();
        app(TrainerAssignmentService::class)->assign($member, $trainers[0], $admin);

        $plan = MembershipPlan::where('code', 'PT10')->firstOrFail();
        (new Subscription)->forceFill([
            'member_id' => $member->id, 'membership_plan_id' => $plan->id, 'plan_name' => $plan->name, 'category' => $plan->category,
            'pt_sessions' => 10, 'price' => $plan->price, 'duration_days' => $plan->duration_days, 'type' => 'new',
            'status' => 'active', 'start_date' => '2026-11-01', 'end_date' => '2027-01-29', 'created_by' => $admin->id,
        ])->save();
        ClassSession::factory()->create([
            'gym_class_id' => GymClass::where('name', 'Zumba')->value('id'), 'trainer_id' => $trainers[1]->id,
            'starts_at' => '2026-12-12 18:00', 'ends_at' => '2026-12-12 19:00',
        ]);

        $this->artisan('demo:payroll')->assertSuccessful();
        $this->artisan('demo:payroll')->assertSuccessful();

        $payroll = Payroll::where('month', '2026-11')->firstOrFail();
        $rows = app(PayrollService::class)->sheet($payroll)['rows'];
        $this->assertGreaterThanOrEqual(2, PtSessionRecord::count());
        $this->assertGreaterThan(10, $rows->sum('class_count'));
        $this->assertSame(1, $rows->where('missing_days', '>', 0)->count());
        // Tháng 11/2026 có 25 ngày thứ Hai đến thứ Bảy, hai người, chừa một ô.
        $this->assertSame(25, $payroll->standard_days);
        $this->assertDatabaseCount('trainer_attendances', 49);

        $missing = $rows->firstWhere('missing_days', '>', 0);
        app(TrainerAttendanceService::class)->save(
            Trainer::findOrFail($missing['trainer_id']),
            Carbon::parse('2026-11-30'),
            ['status' => 'present', 'check_in' => null, 'note' => null],
            $admin,
        );
        app(PayrollService::class)->approve($payroll, app(PayrollService::class)->sheet($payroll)['rows']->sum('total'), $admin);

        $this->artisan('demo:payroll', ['--remove' => true])->assertSuccessful();

        $this->assertSame(0, Payroll::count());
        $this->assertSame(0, PtSessionRecord::count());
        $this->assertSame(1, ClassSession::count());
        $this->assertDatabaseCount('payroll_items', 0);
        // Ô Admin tự chấm không phải dữ liệu demo nên được giữ lại.
        $this->assertDatabaseCount('trainer_attendances', 1);
        $this->assertDatabaseMissing('settings', ['key' => 'demo.payroll.2026-11']);
    }

    public function test_it_refuses_a_month_that_has_not_ended(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));

        $this->artisan('demo:payroll', ['--month' => '2026-12'])->assertFailed();
    }
}
