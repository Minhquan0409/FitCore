<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\GymClass;
use App\Models\User;

/** Danh mục bộ môn chỉ Admin quản lý. */
class GymClassPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function update(User $actor, GymClass $class): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
