<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Quyền quản lý tài khoản. Người dùng sửa hồ sơ của mình qua /api/profile.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function update(User $actor, User $account): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function changeStatus(User $actor, User $account): bool
    {
        return $actor->hasRole(Role::Admin) && ! $actor->is($account);
    }
}
