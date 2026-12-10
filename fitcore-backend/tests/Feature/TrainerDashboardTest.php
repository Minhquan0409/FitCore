<?php

namespace Tests\Feature;

use App\Enums\PlanStatus;
use App\Models\Member;
use App\Models\NutritionPlan;
use App\Models\ProgressRecord;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Số liệu Dashboard Trainer tính từ dữ liệu thật và chỉ gồm hội viên của chính họ. */
class TrainerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Trainer $trainer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 15:00:00'));
        $this->trainer = Trainer::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function assign(Trainer $trainer, ?Member $member = null): Member
    {
        $member ??= Member::factory()->create();
        TrainerAssignment::create(['trainer_id' => $trainer->id, 'member_id' => $member->id, 'assigned_by' => $this->admin->id, 'started_at' => now()]);

        return $member;
    }

    public function test_counts_members_plans_progress_and_pt_sessions(): void
    {
        [$covered, $bare, $inactive] = [$this->assign($this->trainer), $this->assign($this->trainer), $this->assign($this->trainer)];
        $inactive->user->forceFill(['status' => 'inactive'])->save();
        $this->assign(Trainer::factory()->create());

        WorkoutPlan::factory()->create(['member_id' => $covered->id, 'trainer_id' => $this->trainer->id, 'status' => PlanStatus::Active, 'created_by' => $this->trainer->user_id]);
        NutritionPlan::factory()->create(['member_id' => $covered->id, 'trainer_id' => $this->trainer->id, 'status' => PlanStatus::Draft, 'created_by' => $this->trainer->user_id]);
        ProgressRecord::factory()->create(['member_id' => $covered->id, 'recorded_on' => today()->subDays(3)]);
        ProgressRecord::factory()->create(['member_id' => $bare->id, 'recorded_on' => today()->subDays(45)]);

        $subscription = Subscription::factory()->create(['member_id' => $covered->id]);
        $record = fn (array $attributes) => (new PtSessionRecord)->forceFill([
            'subscription_id' => $subscription->id, 'member_id' => $covered->id, 'trainer_id' => $this->trainer->id,
            'recorded_by' => $this->trainer->user_id, 'idempotency_key' => fake()->unique()->bothify('????????????????'), ...$attributes,
        ])->save();
        $record(['performed_at' => now()]);
        $record(['performed_at' => now()->subHour(), 'voided_at' => now(), 'voided_by' => $this->admin->id, 'void_reason' => 'Nhầm']);
        $record(['performed_at' => now()->subMonth()]);

        $this->actingAs($this->trainer->user)->getJson(route('api.trainer.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.members', 2)
            ->assertJsonPath('data.without_workout_plan', 1)
            ->assertJsonPath('data.without_nutrition_plan', 2)
            ->assertJsonPath('data.stale_progress', 1)
            ->assertJsonPath('data.pt_sessions_this_month', 1)
            ->assertJsonCount(6, 'data.pt_sessions_by_month')
            ->assertJsonPath('data.pt_sessions_by_month.5', ['month' => '2026-12', 'count' => 1])
            ->assertJsonPath('data.pt_sessions_by_month.4', ['month' => '2026-11', 'count' => 1])
            ->assertJsonCount(1, 'data.attention')
            ->assertJsonPath('data.attention.0.id', $bare->id)
            ->assertJsonCount(2, 'data.attention.0.reasons');
    }

    public function test_empty_trainer_gets_zeros(): void
    {
        $this->actingAs($this->trainer->user)->getJson(route('api.trainer.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.members', 0)
            ->assertJsonPath('data.attention', []);
    }

    public function test_other_roles_are_forbidden(): void
    {
        $this->actingAs($this->admin)->getJson(route('api.trainer.dashboard'))->assertForbidden();
        $this->actingAs(Member::factory()->create()->user)->getJson(route('api.trainer.dashboard'))->assertForbidden();
    }
}
