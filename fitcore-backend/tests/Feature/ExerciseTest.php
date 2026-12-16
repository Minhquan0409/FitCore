<?php

namespace Tests\Feature;

use App\Enums\CatalogStatus;
use App\Models\Exercise;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\User;
use Database\Seeders\ExerciseCatalogSeeder;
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

    public function test_instructions_are_saved_and_length_limited(): void
    {
        $this->actingAs(Trainer::factory()->create()->user);
        $instructions = "Chuẩn bị:\n- Đứng thẳng.";

        $this->postJson(route('api.staff.exercises.store'), ['name' => 'Squat', 'instructions' => $instructions])
            ->assertCreated()->assertJsonPath('data.instructions', $instructions);
        $this->postJson(route('api.staff.exercises.store'), ['name' => 'Plank', 'instructions' => str_repeat('a', 5001)])
            ->assertJsonValidationErrors('instructions');
    }

    public function test_youtube_links_are_normalised_and_can_be_cleared(): void
    {
        $this->actingAs(Trainer::factory()->create()->user);
        $canonical = 'https://www.youtube.com/watch?v=abcDEF_-123';

        foreach ([
            $canonical,
            'https://youtu.be/abcDEF_-123?si=xyz',
            'https://m.youtube.com/watch?t=10&v=abcDEF_-123',
            'https://www.youtube.com/shorts/abcDEF_-123',
            'https://www.youtube.com/embed/abcDEF_-123',
            'youtube.com/live/abcDEF_-123',
        ] as $index => $url) {
            $this->postJson(route('api.staff.exercises.store'), ['name' => "Bài $index", 'video_url' => $url])
                ->assertCreated()->assertJsonPath('data.video_url', $canonical)->assertJsonPath('data.video_id', 'abcDEF_-123');
        }

        $exercise = Exercise::firstWhere('name', 'Bài 0');
        $payload = ['name' => 'Bài 0', 'status' => 'active'];

        // Không gửi trường video thì giữ nguyên; gửi chuỗi rỗng thì gỡ video.
        $this->putJson(route('api.staff.exercises.update', $exercise), $payload)->assertOk()->assertJsonPath('data.video_url', $canonical);
        $this->putJson(route('api.staff.exercises.update', $exercise), [...$payload, 'video_url' => ''])
            ->assertOk()->assertJsonPath('data.video_url', null)->assertJsonPath('data.video_id', null);
    }

    public function test_non_youtube_or_malformed_video_links_are_rejected(): void
    {
        $this->actingAs(Trainer::factory()->create()->user);

        foreach ([
            'https://vimeo.com/123456',
            'https://youtube.com.evil.example/watch?v=abcDEF_-123',
            'https://evil.example/?u=https://youtu.be/abcDEF_-123',
            'https://www.youtube.com/watch?v=ngan',
            'https://www.youtube.com/watch?v[]=abcDEF_-123',
            'https://www.youtube.com/@kenh',
            'javascript:alert(1)',
        ] as $url) {
            $this->postJson(route('api.staff.exercises.store'), ['name' => 'Squat', 'video_url' => $url])
                ->assertJsonValidationErrors('video_url');
        }

        $this->assertDatabaseCount('exercises', 0);
    }

    public function test_catalog_seeder_fills_blanks_without_duplicating_or_overwriting(): void
    {
        Exercise::factory()->create(['name' => 'Squat', 'muscle_group' => 'Đùi', 'status' => CatalogStatus::Inactive]);

        $this->seed(ExerciseCatalogSeeder::class);
        $count = Exercise::count();
        $this->seed(ExerciseCatalogSeeder::class);

        $this->assertSame($count, Exercise::count());
        $this->assertSame(0, Exercise::whereNull('instructions')->count());
        Exercise::all()->each(fn (Exercise $exercise) => $this->assertNotNull($exercise->video_id, $exercise->name));
        $this->assertDatabaseHas('exercises', ['name' => 'Squat', 'muscle_group' => 'Đùi', 'status' => 'inactive']);
        Exercise::all()->each(function (Exercise $exercise): void {
            $this->assertLessThanOrEqual(5000, mb_strlen($exercise->instructions), $exercise->name);
            $this->assertLessThanOrEqual(1000, mb_strlen((string) $exercise->description), $exercise->name);
        });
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
