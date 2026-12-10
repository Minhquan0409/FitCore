<?php

namespace App\Http\Controllers\Api\Staff;

use App\Enums\PlanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ChangePlanStatusRequest;
use App\Http\Requests\Staff\SaveWorkoutPlanRequest;
use App\Http\Resources\WorkoutPlanResource;
use App\Models\Member;
use App\Models\WorkoutPlan;
use App\Services\WorkoutPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Dùng chung cho Admin và huấn luyện viên; Policy quyết định hội viên nào được xử lý. */
class WorkoutPlanController extends Controller
{
    private const RELATIONS = ['items.exercise', 'trainer.user', 'creator'];

    public function __construct(private WorkoutPlanService $plans) {}

    public function index(Member $member): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [WorkoutPlan::class, $member]);

        return WorkoutPlanResource::collection(
            $member->workoutPlans()->with(self::RELATIONS)->orderByDesc('id')->paginate(10),
        );
    }

    public function store(SaveWorkoutPlanRequest $request, Member $member): JsonResponse
    {
        $plan = $this->plans->create($member, $request->user(), $request->planAttributes(), $request->items());

        return (new WorkoutPlanResource($plan->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function update(SaveWorkoutPlanRequest $request, WorkoutPlan $workoutPlan): WorkoutPlanResource
    {
        $plan = $this->plans->update($workoutPlan, $request->user(), $request->planAttributes(), $request->items());

        return new WorkoutPlanResource($plan->load(self::RELATIONS));
    }

    public function updateStatus(ChangePlanStatusRequest $request, WorkoutPlan $workoutPlan): WorkoutPlanResource
    {
        $plan = $this->plans->changeStatus($workoutPlan, $request->user(), PlanStatus::from($request->validated('status')));

        return new WorkoutPlanResource($plan->load(self::RELATIONS));
    }
}
