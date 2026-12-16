<?php

namespace Tests\Feature;

use App\Enums\PlanStatus;
use App\Models\Exercise;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Hội viên xem bài tập trong kế hoạch của chính mình (chỉ đọc). */
class MyWorkoutPlanTest extends TestCase
{
    use RefreshDatabase;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = Member::factory()->create();
    }

    private function plan(Member $member, PlanStatus $status, string $title, array $attributes = []): WorkoutPlan
    {
        $plan = WorkoutPlan::factory()->create([
            'member_id' => $member->id, 'status' => $status, 'title' => $title,
            'created_by' => User::factory()->trainer(), ...$attributes,
        ]);
        WorkoutPlanItem::factory()->create([
            'workout_plan_id' => $plan->id,
            'exercise_id' => Exercise::factory()->create(['name' => "Bài của $title", 'instructions' => "Cách tập $title", 'video_url' => 'https://www.youtube.com/watch?v=abcDEF_-123'])->id,
        ]);

        return $plan;
    }

    public function test_member_sees_active_and_archived_plans_with_their_exercises_but_never_drafts(): void
    {
        $this->plan($this->member, PlanStatus::Draft, 'Nháp');
        $this->plan($this->member, PlanStatus::Archived, 'Cũ');
        $this->plan($this->member, PlanStatus::Active, 'Hiện tại');

        $this->actingAs($this->member->user)->getJson(route('api.my.workout-plans'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Hiện tại')
            ->assertJsonPath('data.0.items.0.exercise.name', 'Bài của Hiện tại')
            ->assertJsonPath('data.0.items.0.exercise.instructions', 'Cách tập Hiện tại')
            ->assertJsonPath('data.0.items.0.exercise.video_id', 'abcDEF_-123')
            ->assertJsonPath('data.1.title', 'Cũ');
    }

    public function test_member_never_sees_other_members_plans(): void
    {
        $this->plan(Member::factory()->create(), PlanStatus::Active, 'Của người khác');

        $this->actingAs($this->member->user)->getJson(route('api.my.workout-plans'))
            ->assertOk()->assertJsonCount(0, 'data');
        // Không có tham số nào để đổi sang hội viên khác.
        $this->getJson(route('api.my.workout-plans', ['member' => Member::factory()->create()->id]))
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_response_hides_management_details_from_the_member(): void
    {
        $trainer = Trainer::factory()->create();
        $this->plan($this->member, PlanStatus::Active, 'Hiện tại', ['trainer_id' => $trainer->id]);

        $this->actingAs($this->member->user)->getJson(route('api.my.workout-plans'))
            ->assertOk()
            ->assertJsonPath('data.0.trainer_name', $trainer->user->name)
            ->assertJsonMissingPath('data.0.created_by')
            ->assertJsonMissingPath('data.0.next_statuses')
            ->assertJsonMissingPath('data.0.editable');
    }

    public function test_staff_and_guests_cannot_use_the_member_endpoint(): void
    {
        $this->getJson(route('api.my.workout-plans'))->assertUnauthorized();
        $this->actingAs(Trainer::factory()->create()->user)->getJson(route('api.my.workout-plans'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->getJson(route('api.my.workout-plans'))->assertForbidden();
    }

    public function test_member_cannot_change_plans_through_staff_routes(): void
    {
        $plan = $this->plan($this->member, PlanStatus::Active, 'Hiện tại');
        $this->actingAs($this->member->user);

        $this->putJson(route('api.staff.workout-plans.update', $plan), ['title' => 'Sửa'])->assertForbidden();
        $this->patchJson(route('api.staff.workout-plans.status', $plan), ['status' => 'archived'])->assertForbidden();
        $this->assertSame(PlanStatus::Active, $plan->fresh()->status);
    }
}
