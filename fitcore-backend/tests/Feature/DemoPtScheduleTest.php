<?php

namespace Tests\Feature;

use App\Console\Commands\SimulateDemoPtSchedule;
use App\Enums\PlanCategory;
use App\Enums\PtAppointmentStatus;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\PtAppointment;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use App\Services\PtAppointmentCoverage;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoPtScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28 10:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->seed(PlanCatalogSeeder::class);

        $plan = MembershipPlan::query()->where('code', 'PT30')->sole();
        $trainers = Trainer::factory()->count(4)->create();

        foreach (range(0, 19) as $i) {
            $member = Member::factory()->create();
            TrainerAssignment::create([
                'trainer_id' => $trainers[$i % 4]->id, 'member_id' => $member->id,
                'assigned_by' => $this->admin->id, 'started_at' => '2026-12-08 09:00:00',
            ]);
            Subscription::factory()->active()->create([
                'member_id' => $member->id, 'membership_plan_id' => $plan->id, 'category' => PlanCategory::Pt,
                'pt_sessions' => 10, 'start_date' => '2026-12-05', 'end_date' => '2027-02-02',
            ]);
        }
    }

    private function inStatus(PtAppointmentStatus $status)
    {
        return PtAppointment::query()->where('status', $status)->get();
    }

    public function test_it_makes_a_week_of_appointments_that_respect_the_rules(): void
    {
        $this->artisan('demo:pt')->assertSuccessful();

        foreach (PtAppointmentStatus::cases() as $status) {
            $this->assertNotEmpty($this->inStatus($status), $status->value);
        }

        $all = PtAppointment::all();
        $this->assertTrue($all->every(fn (PtAppointment $item) => str_starts_with($item->note, SimulateDemoPtSchedule::MARK)));
        $this->assertTrue($all->every(fn (PtAppointment $item) => $item->starts_at->format('H:i') >= '05:30' && $item->ends_at->format('H:i') <= '22:00'));
        $this->assertTrue($all->every(fn (PtAppointment $item) => $item->starts_at->gte('2026-12-14') && $item->starts_at->lt('2027-01-05')));

        // Không trùng giờ của huấn luyện viên hoặc hội viên.
        foreach (['trainer_id', 'member_id'] as $owner) {
            $this->assertSame($all->count(), $all->unique(fn (PtAppointment $item) => $item->{$owner}.'|'.$item->starts_at)->count());
        }

        // Chỉ buổi hoàn thành mới trừ, đúng một bản ghi mỗi buổi.
        $completed = $this->inStatus(PtAppointmentStatus::Completed);
        $this->assertSame($completed->count(), PtSessionRecord::count());
        $this->assertTrue($completed->every(fn (PtAppointment $item) => $item->pt_session_record_id !== null && $item->starts_at->lt(today())));

        // Lịch đang chờ luôn còn buổi và chừa ít nhất một buổi để đặt thêm.
        foreach (Member::all() as $member) {
            $scheduled = $member->ptAppointments()->scheduled()->get();
            $this->assertCount(0, app(PtAppointmentCoverage::class)->uncovered($member, $scheduled));
            $this->assertGreaterThan($scheduled->count(), 10 - $member->ptRecords()->count());
        }

        $scheduled = $this->inStatus(PtAppointmentStatus::Scheduled);
        $this->assertCount(4, $scheduled->filter(fn (PtAppointment $item) => $item->starts_at->isToday()));
        $this->assertTrue($scheduled->contains(fn (PtAppointment $item) => $item->starts_at->isToday() && $item->hasStarted()));
        $this->assertCount(3, $scheduled->filter(fn (PtAppointment $item) => $item->starts_at->isYesterday()));
    }

    public function test_demo_appointments_work_with_the_real_actions(): void
    {
        $this->artisan('demo:pt')->assertSuccessful();

        $waiting = PtAppointment::query()->scheduled()->where('starts_at', '<', now())->firstOrFail();

        $this->actingAs($this->admin)->postJson(route('api.staff.pt-appointments.complete', $waiting))->assertOk();
    }

    public function test_running_twice_adds_nothing_and_remove_restores_only_demo_sessions(): void
    {
        $member = Member::query()->firstOrFail();
        $this->actingAs($this->admin)->postJson(route('api.staff.pt-appointments.store'), [
            'member_id' => $member->id, 'starts_at' => '2027-01-20T09:00', 'duration_minutes' => 60,
        ])->assertCreated();
        $real = PtAppointment::sole()->id;

        $this->artisan('demo:pt')->assertSuccessful();
        $count = PtAppointment::count();
        $this->artisan('demo:pt')->assertSuccessful();
        $this->assertSame($count, PtAppointment::count());

        $this->artisan('demo:pt', ['--remove' => true])->assertSuccessful();

        $this->assertSame([$real], PtAppointment::pluck('id')->all());
        $this->assertSame(0, PtSessionRecord::count());
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('demo:pt')->assertFailed();

        $this->assertSame(0, PtAppointment::count());
    }
}
