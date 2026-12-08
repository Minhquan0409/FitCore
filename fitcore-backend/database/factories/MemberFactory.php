<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'member_code' => 'HV'.fake()->unique()->numerify('######'),
            'gender' => fake()->randomElement(Gender::cases()),
            'date_of_birth' => fake()->dateTimeBetween('-50 years', '-16 years'),
            'joined_at' => today(),
        ];
    }
}
