<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\User;

/**
 * Ghi và sửa điểm danh chỉ dành cho Admin. Hội viên xem lịch sử của mình qua /api/my, không nhận ID.
 */
class AttendancePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    /** Check-out và sửa giờ ra. */
    public function update(User $actor, Attendance $attendance): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
