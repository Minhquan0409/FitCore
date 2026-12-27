<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Member;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DemoAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 15:00:00'));
        $this->admin = User::factory()->admin()->create();
    }

    private function subscribers(int $count): void
    {
        Subscription::factory()->count($count)->active()->create(['start_date' => '2026-12-08', 'end_date' => '2026-12-31']);
    }

    public function test_it_fills_only_days_with_eligible_members_and_only_elapsed_time(): void
    {
        $this->subscribers(20);
        $outsider = Member::factory()->create();

        $this->artisan('demo:attendance', ['--days' => 5])->assertSuccessful();

        $visits = Attendance::query()->get();
        $days = $visits->map(fn (Attendance $visit) => $visit->checked_in_at->toDateString())->unique()->sort()->values()->all();

        $this->assertSame(['2026-12-08', '2026-12-09', '2026-12-10'], $days);
        $this->assertFalse($visits->contains('member_id', $outsider->id));

        foreach ($visits as $visit) {
            $this->assertTrue($visit->checked_in_at->lte(now()));
            $this->assertTrue($visit->checked_out_at === null || $visit->checked_out_at->lte(now()));
            $this->assertGreaterThanOrEqual('05:30', $visit->checked_in_at->format('H:i'));
        }
    }

    public function test_running_again_adds_nothing_and_later_runs_extend_today(): void
    {
        $this->subscribers(40);

        $this->artisan('demo:attendance', ['--days' => 2])->assertSuccessful();
        $first = Attendance::query()->count();

        $this->artisan('demo:attendance', ['--days' => 2])->assertSuccessful();
        $this->assertSame($first, Attendance::query()->count());

        $this->travelTo(Carbon::parse('2026-12-10 23:00:00'));
        $this->artisan('demo:attendance', ['--days' => 2])->assertSuccessful();

        $this->assertGreaterThan($first, Attendance::query()->count());
    }

    public function test_scheduled_runs_check_out_visits_and_finish_an_interrupted_day(): void
    {
        $this->subscribers(40);
        $this->travelTo(Carbon::parse('2026-12-10 07:00:00'));
        $this->artisan('demo:attendance', ['--days' => 1])->assertSuccessful();
        $morning = Attendance::query()->count();
        $this->assertGreaterThan(0, Attendance::query()->whereNull('checked_out_at')->count());

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));
        $this->artisan('demo:attendance', ['--days' => 2])->assertSuccessful();

        $yesterday = Attendance::query()->whereDate('checked_in_at', '2026-12-10');
        $this->assertGreaterThan($morning, (clone $yesterday)->count());
        // Chỉ còn lại phần "quên check-out" cố ý.
        $this->assertLessThanOrEqual(3, (clone $yesterday)->whereNull('checked_out_at')->count());
    }

    public function test_a_past_day_that_already_has_visits_is_left_alone(): void
    {
        $this->subscribers(20);
        Attendance::factory()->create([
            'member_id' => Member::query()->value('id'),
            'checked_in_at' => '2026-12-09 08:00:00',
            'checked_out_at' => '2026-12-09 09:00:00',
            'recorded_by' => $this->admin->id,
        ]);

        $this->artisan('demo:attendance', ['--days' => 2])->assertSuccessful();

        $this->assertSame(1, Attendance::query()->whereDate('checked_in_at', '2026-12-09')->count());
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->subscribers(5);
        $this->app['env'] = 'production';

        $this->artisan('demo:attendance')->assertFailed();

        $this->assertSame(0, Attendance::query()->count());
    }
}
