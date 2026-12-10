<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ClassBooking;
use App\Models\User;

/** Hội viên đặt và hủy chỗ của chính mình; Admin hủy được chỗ của mọi hội viên (không đặt thay). */
class ClassBookingPolicy
{
    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Member);
    }

    public function cancel(User $actor, ClassBooking $booking): bool
    {
        if ($actor->hasRole(Role::Admin)) {
            return true;
        }

        return $actor->hasRole(Role::Member) && $actor->member?->id === $booking->member_id;
    }
}
