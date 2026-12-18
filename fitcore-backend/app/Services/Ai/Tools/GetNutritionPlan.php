<?php

namespace App\Services\Ai\Tools;

use App\Enums\PlanStatus;
use App\Models\Member;
use App\Services\Ai\ChatTool;

/** Kế hoạch dinh dưỡng đang áp dụng của hội viên; bản nháp chưa được giao nên không bao giờ hiển thị. */
class GetNutritionPlan extends ChatTool
{
    public function name(): string
    {
        return 'get_nutrition_plan';
    }

    public function description(): string
    {
        return 'Kế hoạch dinh dưỡng đang áp dụng của hội viên: mục tiêu, các bữa ăn (giờ ăn, món ăn, calo, đạm, tinh bột, chất béo) và tổng của cả ngày.';
    }

    public function parameters(): array
    {
        return $this->schema();
    }

    public function run(Member $member, array $input): array
    {
        $plan = $member->nutritionPlans()
            ->where('status', PlanStatus::Active)
            ->with(['meals', 'trainer.user'])
            ->latest('id')
            ->first();

        if ($plan === null) {
            return ['plan' => null, 'message' => 'Hội viên chưa được giao kế hoạch dinh dưỡng nào đang áp dụng.'];
        }

        $meals = $plan->meals->sortBy([['meal_time', 'asc'], ['id', 'asc']])->values();

        return [
            'plan' => [
                'title' => $plan->title,
                'goal' => $plan->goal,
                'start_date' => $plan->start_date->toDateString(),
                'end_date' => $plan->end_date?->toDateString(),
                'trainer_name' => $plan->trainer?->user->name,
            ],
            'meals' => $meals->map(fn ($meal) => [
                'name' => $meal->name,
                // Cột TIME trả "07:30:00"; chỉ cần giờ và phút.
                'time' => $meal->meal_time ? substr($meal->meal_time, 0, 5) : null,
                'foods' => $meal->foods,
                'calories' => $meal->calories,
                'protein_g' => $meal->protein_g === null ? null : (float) $meal->protein_g,
                'carb_g' => $meal->carb_g === null ? null : (float) $meal->carb_g,
                'fat_g' => $meal->fat_g === null ? null : (float) $meal->fat_g,
            ])->all(),
            'totals' => [
                'calories' => (int) $meals->sum('calories'),
                'protein_g' => round($meals->sum(fn ($meal) => (float) $meal->protein_g), 1),
                'carb_g' => round($meals->sum(fn ($meal) => (float) $meal->carb_g), 1),
                'fat_g' => round($meals->sum(fn ($meal) => (float) $meal->fat_g), 1),
            ],
        ];
    }
}
