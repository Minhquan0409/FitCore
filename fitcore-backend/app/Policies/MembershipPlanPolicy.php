<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\MembershipPlan;
use App\Models\User;

class MembershipPlanPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function update(User $actor, MembershipPlan $plan): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
