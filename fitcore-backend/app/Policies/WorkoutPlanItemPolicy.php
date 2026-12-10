<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkoutPlanItem;

/** Chỉ chính hội viên được giao kế hoạch mới đánh dấu hoàn thành bài tập. */
class WorkoutPlanItemPolicy
{
    public function complete(User $actor, WorkoutPlanItem $item): bool
    {
        return $actor->member?->id === $item->workoutPlan->member_id;
    }
}
