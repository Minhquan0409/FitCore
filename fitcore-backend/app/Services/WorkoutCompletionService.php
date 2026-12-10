<?php

namespace App\Services;

use App\Enums\PlanStatus;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hội viên đánh dấu bài tập đã tập hoặc bỏ dấu. Đặt trạng thái rõ ràng (không đảo) nên gửi lặp không
 * đổi kết quả. Khóa tài khoản hội viên như mọi thao tác ghi khác, nên không lệch với việc lưu trữ kế hoạch.
 */
class WorkoutCompletionService
{
    public function __construct(private MemberCareGuard $guard) {}

    /** @throws ValidationException */
    public function setCompleted(WorkoutPlanItem $item, User $actor, bool $completed): WorkoutPlan
    {
        return DB::transaction(function () use ($item, $actor, $completed) {
            $plan = $item->workoutPlan;
            $this->guard->lock($plan->member, $actor);

            $plan = WorkoutPlan::query()->lockForUpdate()->findOrFail($plan->id);

            if ($plan->status !== PlanStatus::Active) {
                throw ValidationException::withMessages(['completed' => 'Chỉ đánh dấu được bài tập của kế hoạch đang áp dụng.']);
            }

            $current = $plan->items()->findOrFail($item->id);

            // Giữ thời điểm hoàn thành đầu tiên khi bấm lặp lại.
            if ($completed && $current->completed_at === null) {
                $current->update(['completed_at' => now()]);
            } elseif (! $completed && $current->completed_at !== null) {
                $current->update(['completed_at' => null]);
            }

            return $plan;
        }, SubscriptionService::ATTEMPTS);
    }
}
