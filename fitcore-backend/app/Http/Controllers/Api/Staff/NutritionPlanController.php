<?php

namespace App\Http\Controllers\Api\Staff;

use App\Enums\PlanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ChangePlanStatusRequest;
use App\Http\Requests\Staff\SaveNutritionPlanRequest;
use App\Http\Resources\NutritionPlanResource;
use App\Models\Member;
use App\Models\NutritionPlan;
use App\Services\NutritionPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Dùng chung cho Admin và huấn luyện viên; Policy quyết định hội viên nào được xử lý. */
class NutritionPlanController extends Controller
{
    private const RELATIONS = ['meals', 'trainer.user', 'creator'];

    public function __construct(private NutritionPlanService $plans) {}

    public function index(Member $member): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [NutritionPlan::class, $member]);

        return NutritionPlanResource::collection(
            $member->nutritionPlans()->with(self::RELATIONS)->orderByDesc('id')->paginate(10),
        );
    }

    public function store(SaveNutritionPlanRequest $request, Member $member): JsonResponse
    {
        $plan = $this->plans->create($member, $request->user(), $request->planAttributes(), $request->meals());

        return (new NutritionPlanResource($plan->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function update(SaveNutritionPlanRequest $request, NutritionPlan $nutritionPlan): NutritionPlanResource
    {
        $plan = $this->plans->update($nutritionPlan, $request->user(), $request->planAttributes(), $request->meals());

        return new NutritionPlanResource($plan->load(self::RELATIONS));
    }

    public function updateStatus(ChangePlanStatusRequest $request, NutritionPlan $nutritionPlan): NutritionPlanResource
    {
        $plan = $this->plans->changeStatus($nutritionPlan, $request->user(), PlanStatus::from($request->validated('status')));

        return new NutritionPlanResource($plan->load(self::RELATIONS));
    }
}
