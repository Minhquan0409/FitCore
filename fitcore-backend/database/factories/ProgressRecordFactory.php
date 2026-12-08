<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\ProgressRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProgressRecord>
 */
class ProgressRecordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'recorded_by' => User::factory()->trainer(),
            'recorded_on' => today(),
            'weight_kg' => fake()->randomFloat(2, 45, 110),
            'height_cm' => fake()->randomFloat(1, 150, 190),
        ];
    }
}
