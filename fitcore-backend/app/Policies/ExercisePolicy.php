<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/** Thư viện bài tập dùng chung: Admin và huấn luyện viên xem, thêm, sửa và ngừng áp dụng. */
class ExercisePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin) || $actor->hasRole(Role::Trainer);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor): bool
    {
        return $this->viewAny($actor);
    }
}
