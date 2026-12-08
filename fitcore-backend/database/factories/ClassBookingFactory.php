<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassBooking>
 */
class ClassBookingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'class_session_id' => ClassSession::factory(),
            'member_id' => Member::factory(),
            'status' => BookingStatus::Booked,
            'booked_at' => now(),
        ];
    }
}
