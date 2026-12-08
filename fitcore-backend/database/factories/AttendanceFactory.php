<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'checked_in_at' => now(),
            'recorded_by' => User::factory()->admin(),
        ];
    }
}
