<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WorkoutPlanResource;
use App\Models\WorkoutPlanItem;
use App\Services\WorkoutCompletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Đánh dấu bài tập đã tập; trả lại cả kế hoạch để giao diện cập nhật số bài đã hoàn thành. */
class MyWorkoutItemController extends Controller
{
    public function __construct(private WorkoutCompletionService $completion) {}

    public function __invoke(Request $request, WorkoutPlanItem $item): WorkoutPlanResource
    {
        Gate::authorize('complete', $item);

        $data = $request->validate(['completed' => ['required', 'boolean']], attributes: ['completed' => 'trạng thái hoàn thành']);

        $plan = $this->completion->setCompleted($item, $request->user(), $data['completed']);

        return new WorkoutPlanResource($plan->load(['items.exercise', 'trainer.user', 'creator']));
    }
}
