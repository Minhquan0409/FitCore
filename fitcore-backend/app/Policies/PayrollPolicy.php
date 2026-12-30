<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Lập, xem, duyệt bảng lương và sửa đơn giá chỉ dành cho Admin. Huấn luyện viên xem phiếu của mình
 * qua route riêng, chỉ truy vấn theo chính họ.
 */
class PayrollPolicy
{
    public function manage(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
