<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Member;
use App\Models\PtAppointment;
use App\Models\User;
use App\Policies\Concerns\ChecksTrainerScope;

/**
 * Admin xếp và xử lý mọi lịch PT. Huấn luyện viên chỉ xếp cho hội viên đang được phân công,
 * và chỉ xử lý lịch của chính mình với những hội viên đó.
 */
class PtAppointmentPolicy
{
    use ChecksTrainerScope;

    public function create(User $actor, Member $member): bool
    {
        return $this->handles($actor, $member);
    }

    public function manage(User $actor, PtAppointment $appointment): bool
    {
        if ($actor->hasRole(Role::Admin)) {
            return true;
        }

        return $appointment->trainer_id === $actor->trainer?->id && $this->handles($actor, $appointment->member);
    }
}
