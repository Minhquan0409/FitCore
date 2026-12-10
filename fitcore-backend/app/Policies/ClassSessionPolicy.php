<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ClassSession;
use App\Models\User;

/**
 * Admin tạo, sửa, hủy buổi học và xem mọi danh sách đặt chỗ. Huấn luyện viên chỉ xem
 * danh sách đặt chỗ của buổi mình phụ trách. Hội viên xem lịch qua /api/my, không qua Policy này.
 */
class ClassSessionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function update(User $actor, ClassSession $session): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function viewBookings(User $actor, ClassSession $session): bool
    {
        if ($actor->hasRole(Role::Admin)) {
            return true;
        }

        return $actor->hasRole(Role::Trainer) && $actor->trainer?->id === $session->trainer_id;
    }
}
