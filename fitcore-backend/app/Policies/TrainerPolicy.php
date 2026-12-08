<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Trainer;
use App\Models\User;

class TrainerPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function view(User $actor, Trainer $trainer): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function update(User $actor, Trainer $trainer): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
