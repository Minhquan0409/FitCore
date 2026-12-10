<?php

namespace Database\Factories;

use App\Models\Exercise;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkoutPlanItem>
 */
class WorkoutPlanItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workout_plan_id' => WorkoutPlan::factory(),
            'exercise_id' => Exercise::factory(),
            'day_no' => 1,
            'position' => 1,
            'sets' => 3,
            'reps' => 10,
        ];
    }
}
