<?php

namespace App\Policies;

use App\Models\Member;
use App\Models\NutritionPlan;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Policies\Concerns\ChecksTrainerScope;

/**
 * Kế hoạch tập luyện và dinh dưỡng: Admin quản lý mọi kế hoạch, huấn luyện viên chỉ kế hoạch của
 * hội viên đang được phân công (phân công kết thúc thì mất quyền). Hội viên được thêm ở Bước 8.
 */
class CarePlanPolicy
{
    use ChecksTrainerScope;

    public function viewAny(User $actor, Member $member): bool
    {
        return $this->handles($actor, $member);
    }

    public function create(User $actor, Member $member): bool
    {
        return $this->handles($actor, $member);
    }

    /** Dùng cho cả sửa nội dung và đổi trạng thái. */
    public function update(User $actor, WorkoutPlan|NutritionPlan $plan): bool
    {
        return $this->handles($actor, $plan->member);
    }
}
