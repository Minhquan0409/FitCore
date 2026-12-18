<?php

namespace App\Services\Ai\Tools;

use App\Enums\PlanStatus;
use App\Models\Member;
use App\Services\Ai\ChatTool;

/** Kế hoạch tập luyện đang áp dụng của hội viên; bản nháp chưa được giao nên không bao giờ hiển thị. */
class GetWorkoutPlan extends ChatTool
{
    public function name(): string
    {
        return 'get_workout_plan';
    }

    public function description(): string
    {
        return 'Kế hoạch tập luyện đang áp dụng của hội viên: mục tiêu, huấn luyện viên phụ trách, các bài tập theo từng ngày '
            .'(số hiệp, số lần, thời lượng, ghi chú) và bài nào đã hoàn thành.';
    }

    public function parameters(): array
    {
        return $this->schema([
            'day_no' => ['type' => 'integer', 'description' => 'Chỉ lấy bài tập của ngày tập này (1, 2, 3…). Bỏ trống để lấy cả kế hoạch.'],
        ]);
    }

    public function run(Member $member, array $input): array
    {
        $plan = $member->workoutPlans()
            ->where('status', PlanStatus::Active)
            ->with(['items.exercise', 'trainer.user'])
            ->latest('id')
            ->first();

        if ($plan === null) {
            return ['plan' => null, 'message' => 'Hội viên chưa được giao kế hoạch tập luyện nào đang áp dụng.'];
        }

        $items = $plan->items->sortBy([['day_no', 'asc'], ['position', 'asc']])->values();
        $dayNo = $this->integer($input, 'day_no');
        $shown = $dayNo === null ? $items : $items->where('day_no', $dayNo)->values();

        $result = [
            'plan' => [
                'title' => $plan->title,
                'goal' => $plan->goal,
                'start_date' => $plan->start_date->toDateString(),
                'end_date' => $plan->end_date?->toDateString(),
                'trainer_name' => $plan->trainer?->user->name,
                'total' => $items->count(),
                'completed' => $items->whereNotNull('completed_at')->count(),
            ],
            'days' => $shown->groupBy('day_no')->map(fn ($dayItems, $day) => [
                'day_no' => (int) $day,
                'exercises' => $dayItems->map(fn ($item) => [
                    'name' => $item->exercise->name,
                    'muscle_group' => $item->exercise->muscle_group,
                    'sets' => $item->sets,
                    'reps' => $item->reps,
                    'duration_seconds' => $item->duration_seconds,
                    'note' => $item->note,
                    'done' => $item->completed_at !== null,
                ])->all(),
            ])->values()->all(),
        ];

        if ($dayNo !== null && $shown->isEmpty()) {
            $result['message'] = "Kế hoạch không có ngày tập số {$dayNo}.";
        }

        return $result;
    }
}
