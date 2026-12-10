<?php

namespace Tests\Feature;

use App\Enums\PlanStatus;
use App\Models\Attendance;
use App\Models\Exercise;
use App\Models\Meal;
use App\Models\Member;
use App\Models\NutritionPlan;
use App\Models\ProgressRecord;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Khu vực Member: hoàn thành bài tập, xem dinh dưỡng, tiến độ và Dashboard; không chạm được dữ liệu người khác. */
class MemberAreaTest extends TestCase
{
    use RefreshDatabase;

    private Member $member;

    private Member $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 15:00:00'));
        [$this->member, $this->other] = Member::factory()->count(2)->create();
    }

    private function workout(Member $member, PlanStatus $status = PlanStatus::Active, int $items = 2): WorkoutPlan
    {
        $plan = WorkoutPlan::factory()->create(['member_id' => $member->id, 'status' => $status, 'created_by' => User::factory()->trainer()]);
        WorkoutPlanItem::factory()->count($items)->create(['workout_plan_id' => $plan->id, 'exercise_id' => Exercise::factory()]);

        return $plan;
    }

    private function complete(WorkoutPlanItem $item, mixed $completed = true)
    {
        return $this->patchJson(route('api.my.workout-items.completion', $item), ['completed' => $completed]);
    }

    public function test_member_marks_and_unmarks_their_own_exercise(): void
    {
        $item = $this->workout($this->member)->items()->first();
        $this->actingAs($this->member->user);

        $this->complete($item)->assertOk()->assertJsonPath('data.completed_count', 1);
        $first = $item->fresh()->completed_at;
        $this->assertNotNull($first);

        // Gửi lặp không đổi thời điểm đầu tiên.
        $this->travelTo(now()->addHour());
        $this->complete($item)->assertOk()->assertJsonPath('data.completed_count', 1);
        $this->assertTrue($first->equalTo($item->fresh()->completed_at));

        $this->complete($item, false)->assertOk()->assertJsonPath('data.completed_count', 0);
        $this->assertNull($item->fresh()->completed_at);
        $this->complete($item, false)->assertOk();
    }

    public function test_member_cannot_mark_exercises_of_another_member(): void
    {
        $item = $this->workout($this->other)->items()->first();

        $this->actingAs($this->member->user);
        $this->complete($item)->assertForbidden();
        $this->assertNull($item->fresh()->completed_at);
    }

    public function test_only_items_of_an_active_plan_can_be_marked(): void
    {
        $this->actingAs($this->member->user);

        foreach ([PlanStatus::Draft, PlanStatus::Archived] as $status) {
            $item = $this->workout($this->member, $status)->items()->first();
            $this->complete($item)->assertJsonValidationErrors('completed');
            $this->assertNull($item->fresh()->completed_at);
        }
    }

    public function test_completion_input_is_validated_and_staff_cannot_use_the_route(): void
    {
        $item = $this->workout($this->member)->items()->first();

        $this->actingAs($this->member->user);
        $this->patchJson(route('api.my.workout-items.completion', $item), [])->assertJsonValidationErrors('completed');
        $this->complete($item, 'maybe')->assertJsonValidationErrors('completed');
        $this->patchJson(route('api.my.workout-items.completion', 999999), ['completed' => true])->assertNotFound();

        $this->actingAs(User::factory()->admin()->create());
        $this->complete($item)->assertForbidden();
        $this->actingAs(Trainer::factory()->create()->user);
        $this->complete($item)->assertForbidden();
    }

    public function test_inactive_member_cannot_mark_exercises(): void
    {
        $item = $this->workout($this->member)->items()->first();
        $this->member->user->forceFill(['status' => 'inactive'])->save();

        // Middleware tài khoản chặn từ ngoài (401); không có thay đổi nào được ghi.
        $this->actingAs($this->member->user);
        $this->complete($item)->assertUnauthorized();
        $this->assertNull($item->fresh()->completed_at);
    }

    public function test_member_sees_only_their_own_published_nutrition_plans(): void
    {
        $make = function (Member $member, PlanStatus $status, string $title) {
            $plan = NutritionPlan::factory()->create(['member_id' => $member->id, 'status' => $status, 'title' => $title, 'created_by' => User::factory()->trainer()]);
            Meal::create(['nutrition_plan_id' => $plan->id, 'name' => 'Sáng', 'foods' => 'Yến mạch', 'calories' => 400]);
        };
        $make($this->member, PlanStatus::Draft, 'Nháp');
        $make($this->member, PlanStatus::Active, 'Hiện tại');
        $make($this->other, PlanStatus::Active, 'Của người khác');

        $this->actingAs($this->member->user)->getJson(route('api.my.nutrition-plans'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Hiện tại')
            ->assertJsonPath('data.0.totals.calories', 400)
            ->assertJsonMissingPath('data.0.created_by')
            ->assertJsonMissingPath('data.0.next_statuses');

        $this->actingAs(Trainer::factory()->create()->user)->getJson(route('api.my.nutrition-plans'))->assertForbidden();
    }

    public function test_member_records_and_reads_only_their_own_progress(): void
    {
        ProgressRecord::factory()->create(['member_id' => $this->other->id, 'weight_kg' => 99]);
        $this->actingAs($this->member->user);

        $this->postJson(route('api.my.progress.store'), ['recorded_on' => '2026-12-10', 'weight_kg' => 70.5, 'waist_cm' => 80])
            ->assertCreated()->assertJsonPath('data.weight_kg', 70.5)->assertJsonMissingPath('data.recorded_by');
        // member_id gửi lên bị bỏ qua.
        $this->postJson(route('api.my.progress.store'), ['recorded_on' => '2026-12-09', 'weight_kg' => 71, 'member_id' => $this->other->id])->assertCreated();

        $this->assertSame(2, ProgressRecord::where('member_id', $this->member->id)->count());
        $this->assertSame(1, ProgressRecord::where('member_id', $this->other->id)->count());
        $this->assertDatabaseHas('progress_records', ['member_id' => $this->member->id, 'recorded_by' => $this->member->user_id]);

        $this->getJson(route('api.my.progress.index'))
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('summary.count', 2)->assertJsonPath('summary.weight_change_kg', -0.5);
    }

    public function test_member_progress_is_validated_and_never_edited_or_deleted_by_the_member(): void
    {
        $record = ProgressRecord::factory()->create(['member_id' => $this->member->id, 'weight_kg' => 70]);
        $this->actingAs($this->member->user);

        $this->postJson(route('api.my.progress.store'), ['recorded_on' => '2026-12-10', 'weight_kg' => 5])->assertJsonValidationErrors('weight_kg');
        $this->postJson(route('api.my.progress.store'), ['recorded_on' => '2027-01-01', 'weight_kg' => 70])->assertJsonValidationErrors('recorded_on');
        $this->postJson(route('api.my.progress.store'), ['recorded_on' => '2026-12-10'])->assertJsonValidationErrors('weight_kg');

        $this->putJson(route('api.staff.progress.update', $record), ['recorded_on' => '2026-12-10', 'weight_kg' => 60])->assertForbidden();
        $this->deleteJson(route('api.staff.progress.destroy', $record))->assertForbidden();
        $this->postJson(route('api.staff.members.progress.store', $this->member), ['recorded_on' => '2026-12-10', 'weight_kg' => 60])->assertForbidden();
        $this->getJson(route('api.staff.members.progress.index', $this->other))->assertForbidden();
        $this->assertSame('70.00', $record->fresh()->weight_kg);
    }

    public function test_staff_cannot_use_the_member_progress_routes(): void
    {
        $this->actingAs(Trainer::factory()->create()->user);

        $this->getJson(route('api.my.progress.index'))->assertForbidden();
        $this->postJson(route('api.my.progress.store'), ['recorded_on' => '2026-12-10', 'weight_kg' => 70])->assertForbidden();
    }

    public function test_dashboard_is_built_from_the_members_own_data(): void
    {
        $trainer = Trainer::factory()->create();
        TrainerAssignment::create(['trainer_id' => $trainer->id, 'member_id' => $this->member->id, 'assigned_by' => User::factory()->admin()->create()->id, 'started_at' => now()]);

        $subscription = Subscription::factory()->active()->create(['member_id' => $this->member->id, 'plan_name' => 'PT 10 buổi', 'category' => 'pt', 'pt_sessions' => 10, 'start_date' => today()->subDays(5), 'end_date' => today()->addDays(25)]);
        Subscription::factory()->active()->create(['member_id' => $this->other->id, 'plan_name' => 'Của người khác']);

        Attendance::factory()->create(['member_id' => $this->member->id, 'checked_in_at' => now()->subDay()]);
        Attendance::factory()->create(['member_id' => $this->member->id, 'checked_in_at' => now()->subMonth()]);
        Attendance::factory()->create(['member_id' => $this->other->id, 'checked_in_at' => now()]);

        $plan = $this->workout($this->member);
        $plan->items()->first()->update(['completed_at' => now()]);
        $this->workout($this->member, PlanStatus::Draft);

        $nutrition = NutritionPlan::factory()->create(['member_id' => $this->member->id, 'status' => PlanStatus::Active, 'created_by' => User::factory()->trainer()]);
        Meal::create(['nutrition_plan_id' => $nutrition->id, 'name' => 'Sáng', 'foods' => 'Trứng', 'calories' => 300]);
        Meal::create(['nutrition_plan_id' => $nutrition->id, 'name' => 'Trưa', 'foods' => 'Cơm', 'calories' => 600]);

        ProgressRecord::factory()->create(['member_id' => $this->member->id, 'recorded_on' => today()->subDays(20), 'weight_kg' => 80]);
        ProgressRecord::factory()->create(['member_id' => $this->member->id, 'recorded_on' => today(), 'weight_kg' => 78]);

        $this->actingAs($this->member->user)->getJson(route('api.my.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.trainer_name', $trainer->user->name)
            ->assertJsonCount(1, 'data.subscriptions')
            ->assertJsonPath('data.subscriptions.0.id', $subscription->id)
            ->assertJsonPath('data.subscriptions.0.days_left', 25)
            ->assertJsonPath('data.subscriptions.0.pt_remaining', 10)
            ->assertJsonPath('data.attendance.this_month', 1)
            ->assertJsonCount(6, 'data.attendance.by_month')
            ->assertJsonPath('data.attendance.by_month.4', ['month' => '2026-11', 'count' => 1])
            ->assertJsonPath('data.workout.total', 2)
            ->assertJsonPath('data.workout.completed', 1)
            ->assertJsonPath('data.nutrition.calories', 900)
            ->assertJsonPath('data.progress.count', 2)
            ->assertJsonPath('data.progress.latest_weight_kg', 78)
            ->assertJsonPath('data.progress.weight_change_kg', -2);
    }

    public function test_dashboard_of_a_new_member_is_empty_and_staff_are_forbidden(): void
    {
        $this->actingAs($this->member->user)->getJson(route('api.my.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.subscriptions', [])
            ->assertJsonPath('data.workout', null)
            ->assertJsonPath('data.nutrition', null)
            ->assertJsonPath('data.attendance.last_check_in', null)
            ->assertJsonPath('data.progress.count', 0);

        $this->actingAs(Trainer::factory()->create()->user)->getJson(route('api.my.dashboard'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('api.my.dashboard'))->assertUnauthorized();
    }
}
