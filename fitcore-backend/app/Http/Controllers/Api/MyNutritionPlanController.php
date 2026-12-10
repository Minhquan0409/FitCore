<?php

namespace App\Http\Controllers\Api;

use App\Enums\PlanStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\NutritionPlanResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Kế hoạch dinh dưỡng của chính hội viên đang đăng nhập; bản nháp chưa được giao nên không hiển thị. */
class MyNutritionPlanController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $member = $request->user()->member ?? abort(404);

        return NutritionPlanResource::collection(
            $member->nutritionPlans()
                ->whereIn('status', [PlanStatus::Active, PlanStatus::Archived])
                ->with(['meals', 'trainer.user', 'creator'])
                ->orderByRaw('status = ? desc', [PlanStatus::Active->value])
                ->orderByDesc('id')
                ->paginate(10),
        );
    }
}
