<?php

namespace Database\Factories;

use App\Enums\CatalogStatus;
use App\Enums\PlanCategory;
use App\Models\MembershipPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MembershipPlan>
 */
class MembershipPlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Gói '.fake()->unique()->numerify('####'),
            'duration_days' => 30,
            'price' => 500000,
            'status' => CatalogStatus::Active,
        ];
    }

    public function pt(int $sessions = 5): static
    {
        return $this->state(fn () => ['category' => PlanCategory::Pt, 'pt_sessions' => $sessions]);
    }

    public function combo(int $sessions = 5): static
    {
        return $this->state(fn () => ['category' => PlanCategory::Combo, 'pt_sessions' => $sessions]);
    }
}
