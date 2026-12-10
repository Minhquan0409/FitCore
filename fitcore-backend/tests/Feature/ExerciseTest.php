<?php

namespace Tests\Feature;

use App\Enums\CatalogStatus;
use App\Models\Exercise;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Thư viện bài tập dùng chung. */
class ExerciseTest extends TestCase
{
    use RefreshDatabase;

    public function test_trainer_can_list_search_and_add_exercises(): void
    {
        Exercise::factory()->create(['name' => 'Squat', 'muscle_group' => 'Chân']);
        Exercise::factory()->create(['name' => 'Bench Press', 'muscle_group' => 'Ngực']);
        $this->actingAs(Trainer::factory()->create()->user);

        $this->getJson(route('api.staff.exercises.index', ['search' => 'chân']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Squat');

        $this->postJson(route('api.staff.exercises.store'), ['name' => 'Deadlift', 'muscle_group' => 'Lưng'])
            ->assertCreated()->assertJsonPath('data.status.value', 'active');
        $this->postJson(route('api.staff.exercises.store'), ['name' => 'Deadlift'])->assertJsonValidationErrors('name');
        $this->postJson(route('api.staff.exercises.store'), ['name' => ''])->assertJsonValidationErrors('name');
        $this->postJson(route('api.staff.exercises.store'), ['name' => 'Plank', 'status' => 'inactive'])->assertJsonValidationErrors('status');
    }

    public function test_trainer_and_admin_can_edit_or_deactivate(): void
    {
        $exercise = Exercise::factory()->create(['name' => 'Squat']);
        $payload = ['name' => 'Back Squat', 'muscle_group' => 'Chân', 'status' => 'inactive'];

        $this->actingAs(Trainer::factory()->create()->user)
            ->putJson(route('api.staff.exercises.update', $exercise), $payload)
            ->assertOk()->assertJsonPath('data.name', 'Back Squat')->assertJsonPath('data.status.label', 'Ngừng áp dụng');

        $this->actingAs(User::factory()->admin()->create())
            ->putJson(route('api.staff.exercises.update', $exercise), [...$payload, 'status' => 'active'])
            ->assertOk()->assertJsonPath('data.status.value', 'active');
        $this->putJson(route('api.staff.exercises.update', $exercise), ['name' => 'Back Squat'])->assertJsonValidationErrors('status');
        $this->putJson(route('api.staff.exercises.update', Exercise::factory()->create()), $payload)->assertJsonValidationErrors('name');
    }

    public function test_members_cannot_edit_exercises(): void
    {
        $this->actingAs(Member::factory()->create()->user)
            ->putJson(route('api.staff.exercises.update', Exercise::factory()->create()), ['name' => 'X', 'status' => 'active'])
            ->assertForbidden();
    }

    public function test_options_list_only_active_exercises(): void
    {
        Exercise::factory()->create(['name' => 'Còn dùng']);
        Exercise::factory()->create(['name' => 'Đã ngừng', 'status' => CatalogStatus::Inactive]);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson(route('api.staff.exercises.options'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Còn dùng');
    }

    public function test_members_cannot_use_the_library(): void
    {
        $this->actingAs(Member::factory()->create()->user);

        $this->getJson(route('api.staff.exercises.index'))->assertForbidden();
        $this->postJson(route('api.staff.exercises.store'), ['name' => 'X'])->assertForbidden();
    }
}
