<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Member;
use App\Models\PtAppointment;
use App\Models\User;
use App\Policies\Concerns\ChecksTrainerScope;

/**
 * Admin xếp và xử lý mọi lịch PT. Huấn luyện viên chỉ xếp cho hội viên đang được phân công, và chỉ xử lý
 * buổi do chính mình dạy: của hội viên đó, hoặc buổi được Admin phân dạy thay.
 */
class PtAppointmentPolicy
{
    use ChecksTrainerScope;

    public function create(User $actor, Member $member): bool
    {
        return $this->handles($actor, $member);
    }

    /** Hội viên chỉ báo nghỉ được lịch của chính mình. */
    public function reportAbsence(User $actor, PtAppointment $appointment): bool
    {
        return $actor->member !== null && $appointment->member_id === $actor->member->id;
    }

    public function manage(User $actor, PtAppointment $appointment): bool
    {
        if ($actor->hasRole(Role::Admin)) {
            return true;
        }

        return $appointment->trainer_id === $actor->trainer?->id
            && ($appointment->isSubstituted() || $this->handles($actor, $appointment->member));
    }

    /** Chỉ Admin phân người dạy thay. */
    public function substitute(User $actor, PtAppointment $appointment): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
