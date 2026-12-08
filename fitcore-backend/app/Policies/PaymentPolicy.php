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

    /** Xác nhận, đóng hoặc hoàn tiền giao dịch. */
    public function process(User $actor, Payment $payment): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
