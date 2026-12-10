<?php

namespace App\Policies\Concerns;

use App\Enums\Role;
use App\Models\Member;
use App\Models\User;

/** Admin xử lý mọi hội viên; huấn luyện viên chỉ hội viên đang được phân công cho mình. */
trait ChecksTrainerScope
{
    private function handles(User $actor, Member $member): bool
    {
        if ($actor->hasRole(Role::Admin)) {
            return true;
        }

        $trainerId = $actor->hasRole(Role::Trainer) ? $actor->trainer?->id : null;

        return $trainerId !== null && $member->currentAssignment()->where('trainer_id', $trainerId)->exists();
    }
}
