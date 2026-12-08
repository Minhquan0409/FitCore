<?php

namespace Database\Factories;

use App\Enums\PlanStatus;
use App\Models\Member;
use App\Models\NutritionPlan;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NutritionPlan>
 */
class NutritionPlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'trainer_id' => Trainer::factory(),
            'created_by' => User::factory()->trainer(),
            'title' => 'Thực đơn cơ bản',
            'start_date' => today(),
            'status' => PlanStatus::Draft,
        ];
    }
}
