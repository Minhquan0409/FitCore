<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Subscription;
use App\Models\User;

/**
 * Quản lý gói đăng ký chỉ dành cho Admin. Hội viên chỉ thanh toán hoặc bỏ đơn của chính mình.
 */
class SubscriptionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function cancel(User $actor, Subscription $subscription): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    /** Tạm ngưng và mở lại. */
    public function suspend(User $actor, Subscription $subscription): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    /** Hội viên thao tác trên đơn mua của mình. */
    public function purchase(User $actor, Subscription $subscription): bool
    {
        return $actor->hasRole(Role::Member) && $subscription->member->user_id === $actor->id;
    }

    public function pay(User $actor, Subscription $subscription): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
