<?php

namespace Tests\Feature;

use App\Enums\CatalogStatus;
use App\Enums\PlanStatus;
use App\Models\Exercise;
use App\Models\Member;
use App\Models\NutritionPlan;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kế hoạch tập luyện và dinh dưỡng: phân quyền theo phân công, validation, vòng đời, đồng bộ dòng con. */
class CarePlanTest extends TestCase
{
    use RefreshDatabase;

    private Trainer $trainer;

    private Member $member;

    private Exercise $squat;

    private Exercise $plank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trainer = Trainer::factory()->create();
        $this->member = $this->assignedMember($this->trainer);
        [$this->squat, $this->plank] = Exercise::factory()->count(2)->create();
    }

    private function assignedMember(Trainer $trainer): Member
    {
        $member = Member::factory()->create();
        TrainerAssignment::create([
            'trainer_id' => $trainer->id,
            'member_id' => $member->id,
            'assigned_by' => User::factory()->admin()->create()->id,
            'started_at' => now(),
        ]);

        return $member;
    }

    private function asTrainer(?Trainer $trainer = null): static
    {
        return $this->actingAs(($trainer ?? $this->trainer)->user);
    }

    private function workoutPayload(array $overrides = []): array
    {
        return [
            'title' => 'Tăng cơ 8 tuần',
            'goal' => 'Tăng cơ',
            'start_date' => today()->toDateString(),
            'end_date' => today()->addWeeks(8)->toDateString(),
            'items' => [
                ['exercise_id' => $this->squat->id, 'day_no' => 1, 'sets' => 4, 'reps' => 10],
                ['exercise_id' => $this->plank->id, 'day_no' => 1, 'duration_seconds' => 60, 'note' => 'Giữ thẳng lưng'],
            ],
            ...$overrides,
        ];
    }

    private function mealPayload(array $overrides = []): array
    {
        return [
            'title' => 'Thực đơn giảm mỡ',
            'start_date' => today()->toDateString(),
            'meals' => [
                ['name' => 'Bữa sáng', 'meal_time' => '07:30', 'foods' => 'Yến mạch, trứng', 'calories' => 450, 'protein_g' => 25.5, 'carb_g' => 50, 'fat_g' => 12],
                ['name' => 'Bữa trưa', 'meal_time' => '12:00', 'foods' => 'Ức gà, cơm gạo lứt', 'calories' => 650, 'protein_g' => 45, 'carb_g' => 70, 'fat_g' => 15.5],
            ],
            ...$overrides,
        ];
    }

    private function createWorkout(array $overrides = [], ?Member $member = null): WorkoutPlan
    {
        $id = $this->postJson(route('api.staff.members.workout-plans.store', $member ?? $this->member), $this->workoutPayload($overrides))
            ->assertCreated()->json('data.id');

        return WorkoutPlan::findOrFail($id);
    }

    private function setStatus(WorkoutPlan|NutritionPlan $plan, string $status)
    {
        $route = $plan instanceof WorkoutPlan ? 'api.staff.workout-plans.status' : 'api.staff.nutrition-plans.status';

        return $this->patchJson(route($route, $plan), ['status' => $status]);
    }

    public function test_trainer_creates_a_draft_workout_plan_for_an_assigned_member(): void
    {
        $this->asTrainer()
            ->postJson(route('api.staff.members.workout-plans.store', $this->member), $this->workoutPayload())
            ->assertCreated()
            ->assertJsonPath('data.status.value', 'draft')
            ->assertJsonPath('data.trainer_name', $this->trainer->user->name)
            ->assertJsonPath('data.items.0.exercise.name', $this->squat->name)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.next_statuses.0.value', 'active');

        $this->assertDatabaseHas('workout_plans', ['member_id' => $this->member->id, 'trainer_id' => $this->trainer->id, 'created_by' => $this->trainer->user_id]);
    }

    public function test_admin_creates_plans_for_any_member_without_a_trainer(): void
    {
        $stranger = Member::factory()->create();
        $this->actingAs(User::factory()->admin()->create());

        $plan = $this->createWorkout(member: $stranger);

        $this->assertNull($plan->trainer_id);
        $this->postJson(route('api.staff.members.nutrition-plans.store', $stranger), $this->mealPayload())->assertCreated();
    }

    public function test_trainer_cannot_touch_members_outside_their_assignment(): void
    {
        $this->asTrainer();
        $plan = $this->createWorkout();
        $other = $this->assignedMember(Trainer::factory()->create());

        $this->getJson(route('api.staff.members.workout-plans.index', $other))->assertForbidden();
        $this->postJson(route('api.staff.members.workout-plans.store', $other), $this->workoutPayload())->assertForbidden();
        $this->postJson(route('api.staff.members.nutrition-plans.store', $other), $this->mealPayload())->assertForbidden();
        $this->getJson(route('api.staff.members.show', $other))->assertForbidden();

        $this->asTrainer(Trainer::factory()->create());
        $this->putJson(route('api.staff.workout-plans.update', $plan), $this->workoutPayload())->assertForbidden();
        $this->setStatus($plan, 'active')->assertForbidden();
    }

    public function test_trainer_loses_access_when_the_assignment_ends(): void
    {
        $this->asTrainer();
        $plan = $this->createWorkout();

        $this->member->currentAssignment()->update(['ended_at' => now()]);

        $this->getJson(route('api.staff.members.workout-plans.index', $this->member))->assertForbidden();
        $this->putJson(route('api.staff.workout-plans.update', $plan), $this->workoutPayload())->assertForbidden();
        $this->postJson(route('api.staff.members.progress.store', $this->member), ['recorded_on' => today()->toDateString(), 'weight_kg' => 70])->assertForbidden();
    }

    public function test_members_and_guests_have_no_access(): void
    {
        $this->getJson(route('api.staff.members.workout-plans.index', $this->member))->assertUnauthorized();

        $this->actingAs($this->member->user)
            ->getJson(route('api.staff.members.workout-plans.index', $this->member))->assertForbidden();
        $this->postJson(route('api.staff.members.workout-plans.store', $this->member), $this->workoutPayload())->assertForbidden();
    }

    public function test_workout_validation(): void
    {
        $this->asTrainer();
        $store = fn (array $overrides) => $this->postJson(route('api.staff.members.workout-plans.store', $this->member), $this->workoutPayload($overrides));

        $store(['items' => []])->assertJsonValidationErrors('items');
        $store(['title' => ''])->assertJsonValidationErrors('title');
        $store(['end_date' => today()->subDay()->toDateString()])->assertJsonValidationErrors('end_date');
        $store(['items' => [['exercise_id' => 999999, 'day_no' => 1, 'sets' => 3, 'reps' => 10]]])->assertJsonValidationErrors('items.0.exercise_id');
        $store(['items' => [['exercise_id' => $this->squat->id, 'day_no' => 8, 'sets' => 3, 'reps' => 10]]])->assertJsonValidationErrors('items.0.day_no');
        $store(['items' => [['exercise_id' => $this->squat->id, 'day_no' => 1, 'sets' => 3]]])->assertJsonValidationErrors('items.0.sets');
        $store(['items' => [['exercise_id' => $this->squat->id, 'day_no' => 1, 'sets' => 0, 'reps' => 10]]])->assertJsonValidationErrors('items.0.sets');

        $this->assertDatabaseCount('workout_plans', 0);
    }

    public function test_inactive_exercise_cannot_be_added_to_a_plan(): void
    {
        $this->squat->update(['status' => CatalogStatus::Inactive]);
        $this->asTrainer()
            ->postJson(route('api.staff.members.workout-plans.store', $this->member), $this->workoutPayload())
            ->assertJsonValidationErrors(['items' => 'ngừng áp dụng']);
        $this->assertDatabaseCount('workout_plans', 0);
    }

    public function test_inactive_member_cannot_receive_a_new_plan(): void
    {
        $this->member->user->forceFill(['status' => 'inactive'])->save();

        $this->asTrainer()
            ->postJson(route('api.staff.members.workout-plans.store', $this->member), $this->workoutPayload())
            ->assertJsonValidationErrors(['member' => 'ngừng hoạt động']);
    }

    public function test_only_one_plan_per_kind_can_be_active(): void
    {
        $this->asTrainer();
        $first = $this->createWorkout();
        $second = $this->createWorkout(['title' => 'Giáo án khác']);

        $this->setStatus($first, 'active')->assertOk()->assertJsonPath('data.status.value', 'active');
        $this->setStatus($second, 'active')->assertJsonValidationErrors(['status' => 'đang áp dụng']);

        $this->setStatus($first, 'archived')->assertOk();
        $this->setStatus($second, 'active')->assertOk();

        // Kế hoạch dinh dưỡng đếm riêng, không bị kế hoạch tập chặn.
        $nutritionId = $this->postJson(route('api.staff.members.nutrition-plans.store', $this->member), $this->mealPayload())->json('data.id');
        $this->setStatus(NutritionPlan::findOrFail($nutritionId), 'active')->assertOk();
    }

    public function test_status_follows_a_one_way_lifecycle(): void
    {
        $this->asTrainer();
        $plan = $this->createWorkout();

        $this->setStatus($plan, 'draft')->assertJsonValidationErrors('status');
        $this->setStatus($plan, 'bogus')->assertJsonValidationErrors('status');
        $this->setStatus($plan, 'archived')->assertOk()->assertJsonPath('data.editable', false);

        $this->setStatus($plan, 'active')->assertJsonValidationErrors(['status' => 'Không thể chuyển']);
        $this->putJson(route('api.staff.workout-plans.update', $plan), $this->workoutPayload())->assertJsonValidationErrors(['status' => 'đã lưu trữ']);
        $this->assertSame(PlanStatus::Archived, $plan->fresh()->status);
    }

    public function test_plan_that_already_ended_cannot_be_activated(): void
    {
        $this->asTrainer();
        $plan = $this->createWorkout(['start_date' => today()->toDateString(), 'end_date' => today()->toDateString()]);
        $plan->update(['start_date' => today()->subDays(10), 'end_date' => today()->subDay()]);

        $this->setStatus($plan, 'active')->assertJsonValidationErrors(['status' => 'quá ngày kết thúc']);
    }

    public function test_update_keeps_completion_for_unchanged_exercises_and_resets_it_when_changed(): void
    {
        $this->asTrainer();
        $plan = $this->createWorkout();
        [$keep, $swap] = $plan->items()->orderBy('position')->get();
        $keep->update(['completed_at' => now()]);
        $swap->update(['completed_at' => now()]);
        $lunge = Exercise::factory()->create();

        $this->putJson(route('api.staff.workout-plans.update', $plan), $this->workoutPayload([
            'title' => 'Đã sửa',
            'items' => [
                ['id' => $swap->id, 'exercise_id' => $lunge->id, 'day_no' => 2, 'sets' => 3, 'reps' => 12],
                ['id' => $keep->id, 'exercise_id' => $this->squat->id, 'day_no' => 1, 'sets' => 5, 'reps' => 5],
                ['exercise_id' => $this->plank->id, 'day_no' => 3, 'duration_seconds' => 45],
            ],
        ]))->assertOk()->assertJsonPath('data.title', 'Đã sửa')->assertJsonCount(3, 'data.items');

        $this->assertNotNull($keep->fresh()->completed_at);
        $this->assertSame(5, $keep->fresh()->sets);
        $this->assertNull($swap->fresh()->completed_at);
        $this->assertSame(1, $swap->fresh()->position);
    }

    public function test_update_deletes_missing_rows_and_rejects_foreign_row_ids(): void
    {
        $this->asTrainer();
        $plan = $this->createWorkout();
        $first = $plan->items()->orderBy('position')->first();
        $foreign = WorkoutPlanItem::factory()->create(['workout_plan_id' => $this->createWorkout(['title' => 'Kế hoạch khác'])->id, 'exercise_id' => $this->squat->id]);

        $this->putJson(route('api.staff.workout-plans.update', $plan), $this->workoutPayload([
            'items' => [['id' => $foreign->id, 'exercise_id' => $this->squat->id, 'day_no' => 1, 'sets' => 3, 'reps' => 10]],
        ]))->assertJsonValidationErrors(['items' => 'không thuộc']);
        $this->assertSame(2, $plan->items()->count());

        $this->putJson(route('api.staff.workout-plans.update', $plan), $this->workoutPayload([
            'items' => [['id' => $first->id, 'exercise_id' => $first->exercise_id, 'day_no' => 1, 'sets' => 3, 'reps' => 10]],
        ]))->assertOk()->assertJsonCount(1, 'data.items');
        $this->assertSame(1, $plan->items()->count());
    }

    public function test_existing_row_may_keep_an_exercise_that_was_later_deactivated(): void
    {
        $this->asTrainer();
        $plan = $this->createWorkout();
        $this->squat->update(['status' => CatalogStatus::Inactive]);
        $items = $plan->items()->orderBy('position')->get();

        $this->putJson(route('api.staff.workout-plans.update', $plan), $this->workoutPayload([
            'items' => $items->map(fn ($item) => ['id' => $item->id, 'exercise_id' => $item->exercise_id, 'day_no' => 1, 'sets' => 3, 'reps' => 10])->all(),
        ]))->assertOk();
    }

    public function test_index_lists_plans_with_items_and_status_labels(): void
    {
        $this->asTrainer();
        $this->createWorkout();

        $this->getJson(route('api.staff.members.workout-plans.index', $this->member))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status.label', 'Bản nháp')
            ->assertJsonPath('data.0.items.1.duration_seconds', 60)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_nutrition_plan_is_created_with_meal_totals(): void
    {
        $this->asTrainer()
            ->postJson(route('api.staff.members.nutrition-plans.store', $this->member), $this->mealPayload())
            ->assertCreated()
            ->assertJsonPath('data.meals.0.name', 'Bữa sáng')
            ->assertJsonPath('data.meals.0.meal_time', '07:30')
            ->assertJsonPath('data.totals.calories', 1100)
            ->assertJsonPath('data.totals.protein_g', 70.5);
    }

    public function test_nutrition_validation_and_meal_sync(): void
    {
        $this->asTrainer();
        $store = fn (array $overrides) => $this->postJson(route('api.staff.members.nutrition-plans.store', $this->member), $this->mealPayload($overrides));

        $store(['meals' => []])->assertJsonValidationErrors('meals');
        $store(['meals' => [['name' => 'Sáng', 'foods' => '', 'calories' => 100]]])->assertJsonValidationErrors('meals.0.foods');
        $store(['meals' => [['name' => 'Sáng', 'foods' => 'Cơm', 'calories' => -5]]])->assertJsonValidationErrors('meals.0.calories');
        $store(['meals' => [['name' => 'Sáng', 'foods' => 'Cơm', 'meal_time' => '25:00']]])->assertJsonValidationErrors('meals.0.meal_time');
        $store(['meals' => [['name' => 'Sáng', 'foods' => 'Cơm', 'protein_g' => 5000]]])->assertJsonValidationErrors('meals.0.protein_g');

        $plan = NutritionPlan::findOrFail($store([])->assertCreated()->json('data.id'));
        $kept = $plan->meals()->orderBy('meal_time')->first();

        $this->putJson(route('api.staff.nutrition-plans.update', $plan), $this->mealPayload([
            'meals' => [['id' => $kept->id, 'name' => 'Bữa sáng nhẹ', 'foods' => 'Sữa chua', 'calories' => 200]],
        ]))->assertOk()->assertJsonCount(1, 'data.meals')->assertJsonPath('data.meals.0.name', 'Bữa sáng nhẹ');
        $this->assertSame(1, $plan->meals()->count());
    }

    public function test_staff_member_summary_hides_contact_details(): void
    {
        $this->asTrainer()
            ->getJson(route('api.staff.members.show', $this->member))
            ->assertOk()
            ->assertJsonPath('data.member_code', $this->member->member_code)
            ->assertJsonPath('data.trainer_name', $this->trainer->user->name)
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.phone');
    }
}
