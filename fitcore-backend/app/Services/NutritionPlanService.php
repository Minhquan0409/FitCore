<?php

namespace App\Services;

use App\Models\NutritionPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kế hoạch dinh dưỡng; dòng con là các bữa ăn. */
class NutritionPlanService extends CarePlanService
{
    protected string $childField = 'meals';

    protected function planClass(): string
    {
        return NutritionPlan::class;
    }

    protected function children(Model $plan): HasMany
    {
        return $plan->meals();
    }

    protected function childAttributes(array $row, int $position): array
    {
        return [
            'name' => $row['name'],
            'meal_time' => $row['meal_time'] ?? null,
            'foods' => $row['foods'],
            'calories' => $row['calories'] ?? null,
            'protein_g' => $row['protein_g'] ?? null,
            'carb_g' => $row['carb_g'] ?? null,
            'fat_g' => $row['fat_g'] ?? null,
        ];
    }
}
