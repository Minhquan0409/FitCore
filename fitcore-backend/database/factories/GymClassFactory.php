<?php

namespace Database\Factories;

use App\Enums\CatalogStatus;
use App\Models\GymClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GymClass>
 */
class GymClassFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Lớp '.fake()->unique()->numerify('####'),
            'status' => CatalogStatus::Active,
        ];
    }
}
