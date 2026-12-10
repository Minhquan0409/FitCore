<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Member;
use App\Models\User;
use App\Policies\Concerns\ChecksTrainerScope;

/**
 * Admin quản lý mọi hội viên. Huấn luyện viên chỉ xem hội viên đang được phân công.
 * Quyền của Member được thêm ở Bước 8.
 */
class MemberPolicy
{
    use ChecksTrainerScope;

    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function view(User $actor, Member $member): bool
    {
        return $this->handles($actor, $member);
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
