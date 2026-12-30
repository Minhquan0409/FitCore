<?php

namespace App\Policies;

use App\Models\PtSchedule;
use App\Models\User;

/** Hội viên chỉ rút được yêu cầu của chính mình; duyệt nằm ở route chỉ dành cho Admin. */
class PtSchedulePolicy
{
    public function withdraw(User $actor, PtSchedule $schedule): bool
    {
        return $actor->member !== null && $schedule->member_id === $actor->member->id;
    }
}
