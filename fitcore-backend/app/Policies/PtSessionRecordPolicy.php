<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Member;
use App\Models\PtSessionRecord;
use App\Models\User;

/**
 * Admin xem, ghi và hoàn buổi PT. Huấn luyện viên chỉ xem và ghi cho hội viên đang được phân công.
 */
class PtSessionRecordPolicy
{
    public function view(User $actor, Member $member): bool
    {
        return $this->handles($actor, $member);
    }

    public function record(User $actor, Member $member): bool
    {
        return $this->handles($actor, $member);
    }

    public function void(User $actor, PtSessionRecord $record): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    private function handles(User $actor, Member $member): bool
    {
        if ($actor->hasRole(Role::Admin)) {
            return true;
        }

        $trainerId = $actor->hasRole(Role::Trainer) ? $actor->trainer?->id : null;

        return $trainerId !== null && $member->currentAssignment()->where('trainer_id', $trainerId)->exists();
    }
}
