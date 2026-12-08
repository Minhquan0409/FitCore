<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainerManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_create_and_update_a_trainer(): void
    {
        $id = $this->postJson(route('api.admin.trainers.store'), [
            'name' => 'HLV Mới', 'email' => 'pt@fitcore.test',
            'password' => 'MatKhauMoi1', 'password_confirmation' => 'MatKhauMoi1',
        ])->assertCreated()
            ->assertJsonPath('data.experience_years', 0)
            ->assertJsonPath('data.members_count', 0)
            ->json('data.id');

        $trainer = Trainer::findOrFail($id);
        $this->assertSame(sprintf('PT%06d', $id), $trainer->trainer_code);
        $this->assertSame(Role::Trainer, $trainer->user->role);

        $this->putJson(route('api.admin.trainers.update', $trainer), [
            'name' => 'HLV Đổi Tên', 'email' => 'pt@fitcore.test', 'specialization' => 'Yoga', 'experience_years' => 7,
        ])->assertOk()->assertJsonPath('data.name', 'HLV Đổi Tên')->assertJsonPath('data.experience_years', 7);
    }

    public function test_invalid_data_is_rejected(): void
    {
        $existing = Trainer::factory()->create();

        $this->postJson(route('api.admin.trainers.store'), [
            'name' => '', 'email' => $existing->user->email, 'experience_years' => -1,
        ])->assertJsonValidationErrors(['name', 'email', 'password', 'experience_years']);

        $this->assertDatabaseCount('trainers', 1);
    }

    public function test_list_counts_only_current_members_and_options_skip_inactive(): void
    {
        $trainer = Trainer::factory()->create(['specialization' => 'Boxing']);
        Trainer::factory()->for(User::factory()->trainer()->inactive())->create();

        foreach ([null, null, now()] as $endedAt) {
            TrainerAssignment::create([
                'trainer_id' => $trainer->id, 'member_id' => Member::factory()->create()->id,
                'assigned_by' => auth()->id(), 'started_at' => now(), 'ended_at' => $endedAt,
            ]);
        }

        $this->getJson(route('api.admin.trainers.index', ['search' => 'Boxing']))
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.members_count', 2);
        $this->getJson(route('api.admin.trainers.index', ['status' => 'inactive']))->assertJsonPath('meta.total', 1);
        $this->getJson(route('api.admin.trainers.show', $trainer))->assertJsonPath('data.members_count', 2);
        $this->getJson(route('api.admin.trainers.options'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $trainer->id);
    }
}
