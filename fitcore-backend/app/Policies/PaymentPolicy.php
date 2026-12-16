<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    /** Xem phiếu thu: Admin, hoặc chính hội viên đã trả. */
    public function view(User $actor, Payment $payment): bool
    {
        return $actor->hasRole(Role::Admin)
            || ($actor->hasRole(Role::Member) && $actor->member?->id === $payment->member_id);
    }

    /** Xác nhận, đóng hoặc hoàn tiền giao dịch. */
    public function process(User $actor, Payment $payment): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
