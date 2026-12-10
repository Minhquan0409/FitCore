<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\DescribesCarePlan;
use App\Models\NutritionPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn meals, trainer.user, creator.
 *
 * @mixin NutritionPlan
 */
class NutritionPlanResource extends JsonResource
{
    use DescribesCarePlan;

    public function toArray(Request $request): array
    {
        $meals = $this->meals->sortBy([['meal_time', 'asc'], ['position', 'asc']])->values();

        return [
            ...$this->planHeader($request),
            'meals' => $meals->map(fn ($meal) => [
                'id' => $meal->id,
                'name' => $meal->name,
                // Cột TIME trả "07:30:00"; giao diện chỉ cần giờ và phút.
                'meal_time' => $meal->meal_time ? substr($meal->meal_time, 0, 5) : null,
                'foods' => $meal->foods,
                'calories' => $meal->calories,
                'protein_g' => $meal->protein_g,
                'carb_g' => $meal->carb_g,
                'fat_g' => $meal->fat_g,
            ]),
            'totals' => [
                'calories' => (int) $meals->sum('calories'),
                'protein_g' => round($meals->sum(fn ($meal) => (float) $meal->protein_g), 1),
                'carb_g' => round($meals->sum(fn ($meal) => (float) $meal->carb_g), 1),
                'fat_g' => round($meals->sum(fn ($meal) => (float) $meal->fat_g), 1),
            ],
        ];
    }
}
