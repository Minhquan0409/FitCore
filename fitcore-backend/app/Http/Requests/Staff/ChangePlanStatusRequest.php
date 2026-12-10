<?php

namespace App\Http\Requests\Staff;

use App\Enums\PlanStatus;
use App\Models\NutritionPlan;
use App\Models\WorkoutPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Đổi trạng thái kế hoạch tập luyện hoặc dinh dưỡng (route chứa một trong hai). */
class ChangePlanStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('workoutPlan') ?? $this->route('nutritionPlan');

        return ($plan instanceof WorkoutPlan || $plan instanceof NutritionPlan) && $this->user()->can('update', $plan);
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(PlanStatus::class)]];
    }

    public function attributes(): array
    {
        return ['status' => 'trạng thái'];
    }
}
