<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainerAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->member = Member::factory()->create();
        $this->actingAs($this->admin);
    }

    private function assign(mixed $trainerId, ?Member $member = null)
    {
        return $this->postJson(route('api.admin.members.trainer.assign', $member ?? $this->member), ['trainer_id' => $trainerId]);
    }

    public function test_assign_reassign_and_end_keep_the_full_history(): void
    {
        [$first, $second] = Trainer::factory()->count(2)->create();

        $this->travelTo(now()->subDays(2));
        $this->assign($first->id)->assertOk()->assertJsonPath('data.trainer.id', $first->id);
        $this->travelBack();

        $this->assign($second->id)->assertOk()
            ->assertJsonPath('data.trainer.id', $second->id)
            ->assertJsonCount(2, 'data.assignments')
            ->assertJsonPath('data.assignments.0.ended_at', null)
            ->assertJsonPath('data.assignments.0.assigned_by', $this->admin->name);
        $this->assertSame(1, $this->member->trainerAssignments()->whereNull('ended_at')->count());

        $this->deleteJson(route('api.admin.members.trainer.end', $this->member))
            ->assertOk()->assertJsonPath('data.trainer', null)->assertJsonCount(2, 'data.assignments');
        $this->assertDatabaseCount('trainer_assignments', 2);
    }

    public function test_same_trainer_cannot_be_assigned_twice(): void
    {
        $trainer = Trainer::factory()->create();
        $this->assign($trainer->id)->assertOk();

        $this->assign($trainer->id)->assertJsonValidationErrors(['trainer_id' => 'đang do']);
        $this->assertDatabaseCount('trainer_assignments', 1);
    }

    public function test_inactive_or_unknown_parties_are_rejected(): void
    {
        $inactiveTrainer = Trainer::factory()->for(User::factory()->trainer()->inactive())->create();
        $inactiveMember = Member::factory()->for(User::factory()->inactive())->create();

        $this->assign($inactiveTrainer->id)->assertJsonValidationErrors(['trainer_id' => 'Huấn luyện viên đã ngừng']);
        $this->assign(Trainer::factory()->create()->id, $inactiveMember)->assertJsonValidationErrors(['trainer_id' => 'Hội viên đã ngừng']);
        $this->assign(999999)->assertJsonValidationErrors(['trainer_id']);
        $this->assign(null)->assertJsonValidationErrors(['trainer_id']);
        $this->assertDatabaseCount('trainer_assignments', 0);
    }

    public function test_ending_without_an_assignment_is_rejected(): void
    {
        $this->deleteJson(route('api.admin.members.trainer.end', $this->member))
            ->assertJsonValidationErrors(['trainer_id' => 'chưa được phân công']);
    }

    public function test_trainer_can_be_deactivated_only_after_members_are_moved(): void
    {
        [$first, $second] = Trainer::factory()->count(2)->create();
        $this->assign($first->id)->assertOk();
        $status = route('api.admin.users.status', $first->user);

        $this->patchJson($status, ['status' => 'inactive'])->assertJsonValidationErrors(['status']);

        $this->assign($second->id)->assertOk();
        $this->patchJson($status, ['status' => 'inactive'])->assertOk();
    }
}
