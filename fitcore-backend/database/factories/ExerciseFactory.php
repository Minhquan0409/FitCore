<?php

namespace Database\Factories;

use App\Enums\CatalogStatus;
use App\Models\Exercise;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exercise>
 */
class ExerciseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Bài tập '.fake()->unique()->numerify('####'),
            'muscle_group' => 'Toàn thân',
            'status' => CatalogStatus::Active,
        ];
    }
}
