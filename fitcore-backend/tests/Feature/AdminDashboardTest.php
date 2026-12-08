<?php

namespace Tests\Feature;

use App\Enums\CatalogStatus;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_numbers_come_from_the_database(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $this->actingAs($admin = User::factory()->admin()->create());

        $assigned = Member::factory()->create(['joined_at' => '2026-12-01']);
        Member::factory()->create(['joined_at' => '2026-10-15']);
        Member::factory()->for(User::factory()->inactive())->create(['joined_at' => '2026-07-01']);
        // Ngoài cửa sổ 6 tháng.
        Member::factory()->create(['joined_at' => '2026-06-30']);

        $busy = Trainer::factory()->create();
        Trainer::factory()->create();
        Trainer::factory()->for(User::factory()->trainer()->inactive())->create();
        TrainerAssignment::create(['trainer_id' => $busy->id, 'member_id' => $assigned->id, 'assigned_by' => $admin->id, 'started_at' => now()]);

        MembershipPlan::factory()->create();
        MembershipPlan::factory()->create(['status' => CatalogStatus::Inactive]);

        $this->getJson(route('api.admin.dashboard'))->assertOk()
            ->assertJsonPath('data.members', ['total' => 4, 'active' => 3, 'inactive' => 1, 'new_this_month' => 1, 'without_trainer' => 2])
            ->assertJsonPath('data.trainers', ['total' => 3, 'active' => 2])
            ->assertJsonPath('data.plans', ['total' => 2, 'active' => 1])
            ->assertJsonPath('data.member_growth', [
                ['month' => '2026-07', 'count' => 1],
                ['month' => '2026-08', 'count' => 0],
                ['month' => '2026-09', 'count' => 0],
                ['month' => '2026-10', 'count' => 1],
                ['month' => '2026-11', 'count' => 0],
                ['month' => '2026-12', 'count' => 1],
            ])
            ->assertJsonCount(2, 'data.trainer_load')
            ->assertJsonPath('data.trainer_load.0.id', $busy->id)
            ->assertJsonPath('data.trainer_load.0.members', 1);
    }
}
