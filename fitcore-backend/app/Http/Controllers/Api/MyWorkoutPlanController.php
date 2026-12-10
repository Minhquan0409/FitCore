<?php

namespace App\Http\Controllers\Api;

use App\Enums\PlanStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\WorkoutPlanResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Kế hoạch tập luyện của chính hội viên đang đăng nhập; không nhận ID từ trình duyệt.
 * Bản nháp chưa được giao nên không hiển thị.
 */
class MyWorkoutPlanController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $member = $request->user()->member ?? abort(404);

        return WorkoutPlanResource::collection(
            $member->workoutPlans()
                ->whereIn('status', [PlanStatus::Active, PlanStatus::Archived])
                ->with(['items.exercise', 'trainer.user', 'creator'])
                ->orderByRaw('status = ? desc', [PlanStatus::Active->value])
                ->orderByDesc('id')
                ->paginate(10),
        );
    }
}
