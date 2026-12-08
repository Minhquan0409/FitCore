<?php

namespace Database\Factories;

use App\Models\Trainer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Trainer>
 */
class TrainerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->trainer(),
            'trainer_code' => 'PT'.fake()->unique()->numerify('######'),
            'specialization' => fake()->randomElement(['Strength', 'Cardio', 'Yoga']),
            'experience_years' => fake()->numberBetween(1, 15),
        ];
    }
}
