<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Member;
use App\Models\User;

/**
 * Hiện chỉ Admin. Quyền xem của Trainer và Member được thêm cùng khu vực của họ.
 */
class MemberPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function view(User $actor, Member $member): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function update(User $actor, Member $member): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function assignTrainer(User $actor, Member $member): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
