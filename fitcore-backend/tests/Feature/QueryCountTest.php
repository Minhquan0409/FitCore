<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Chống N+1: số truy vấn của mỗi endpoint danh sách/báo cáo không được tăng theo số bản ghi.
 */
class QueryCountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function seedRows(int $count): void
    {
        $trainer = Trainer::factory()->create();
        for ($i = 0; $i < $count; $i++) {
            $member = Member::factory()->create();
            TrainerAssignment::create(['trainer_id' => $trainer->id, 'member_id' => $member->id, 'assigned_by' => $this->admin->id, 'started_at' => now()]);
            $subscription = Subscription::factory()->active()->create(['member_id' => $member->id]);
            Payment::factory()->create(['subscription_id' => $subscription->id, 'member_id' => $member->id]);
            Attendance::factory()->create(['member_id' => $member->id, 'checked_in_at' => now()->subHour()]);
            $session = ClassSession::factory()->create(['trainer_id' => $trainer->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
            ClassBooking::factory()->create(['class_session_id' => $session->id, 'member_id' => $member->id]);
            Trainer::factory()->create();
            $logger = app(ActivityLogger::class);
            $logger->record('subscription.cancelled', $subscription, ['reason' => 'x'], $this->admin);
            $logger->record('member.updated', $member, ['after' => ['address' => 'x']], $this->admin);
            $logger->record('class_session.updated', $session, ['before' => ['trainer_id' => $trainer->id, 'gym_class_id' => $session->gym_class_id]], $this->admin);
        }
    }

    private function queries(string $routeName): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->getJson(route($routeName))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $routes = [
            'api.admin.members.index', 'api.admin.trainers.index', 'api.admin.users.index', 'api.admin.payments.index',
            'api.admin.attendances.index', 'api.admin.class-sessions.index', 'api.admin.dashboard',
            'api.admin.reports.revenue', 'api.admin.reports.members', 'api.admin.reports.attendance',
            'api.admin.reports.trainers', 'api.admin.reports.classes', 'api.admin.activity-logs.index',
            'api.admin.reports.retention', 'api.admin.reports.retention.at-risk',
        ];

        $this->seedRows(2);
        $before = array_combine($routes, array_map($this->queries(...), $routes));
        $this->seedRows(6);
        $after = array_combine($routes, array_map($this->queries(...), $routes));

        $this->assertSame($before, $after, 'Có endpoint tăng số truy vấn theo số bản ghi (N+1).');
    }

    public function test_lazy_loading_is_enforced_in_tests(): void
    {
        $this->seedRows(2);
        $this->expectException(LazyLoadingViolationException::class);

        Member::query()->get()->each(fn (Member $member) => $member->user->name);
    }
}
