<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['nutrition_plan_id', 'name', 'meal_time', 'foods', 'calories', 'protein_g', 'carb_g', 'fat_g'])]
class Meal extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'protein_g' => 'decimal:1',
            'carb_g' => 'decimal:1',
            'fat_g' => 'decimal:1',
        ];
    }

    public function nutritionPlan(): BelongsTo
    {
        return $this->belongsTo(NutritionPlan::class);
    }
}
