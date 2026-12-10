<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\Staff\Concerns\PlanHeaderRules;
use App\Models\NutritionPlan;
use Illuminate\Foundation\Http\FormRequest;

/** Thêm (theo hội viên) và sửa (theo kế hoạch) kế hoạch dinh dưỡng cùng danh sách bữa ăn. */
class SaveNutritionPlanRequest extends FormRequest
{
    use PlanHeaderRules;

    public function authorize(): bool
    {
        $plan = $this->route('nutritionPlan');

        return $plan instanceof NutritionPlan
            ? $this->user()->can('update', $plan)
            : $this->user()->can('create', [NutritionPlan::class, $this->route('member')]);
    }

    public function rules(): array
    {
        return [
            ...$this->headerRules(),
            'meals' => ['required', 'array', 'min:1', 'max:20'],
            'meals.*.id' => ['nullable', 'integer'],
            'meals.*.name' => ['required', 'string', 'max:255'],
            'meals.*.meal_time' => ['nullable', 'date_format:H:i'],
            'meals.*.foods' => ['required', 'string', 'max:1000'],
            'meals.*.calories' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'meals.*.protein_g' => ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:1000'],
            'meals.*.carb_g' => ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:1000'],
            'meals.*.fat_g' => ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            ...$this->headerAttributes(),
            'meals' => 'danh sách bữa ăn',
            'meals.*.name' => 'tên bữa ăn',
            'meals.*.meal_time' => 'giờ ăn',
            'meals.*.foods' => 'món ăn',
            'meals.*.calories' => 'năng lượng',
            'meals.*.protein_g' => 'đạm',
            'meals.*.carb_g' => 'tinh bột',
            'meals.*.fat_g' => 'chất béo',
        ];
    }

    /** @return list<array<string, mixed>> */
    public function meals(): array
    {
        return $this->validated('meals');
    }
}
