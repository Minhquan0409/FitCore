<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\Staff\Concerns\PlanHeaderRules;
use App\Models\WorkoutPlan;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Thêm (theo hội viên) và sửa (theo kế hoạch) kế hoạch tập luyện cùng danh sách bài tập. */
class SaveWorkoutPlanRequest extends FormRequest
{
    use PlanHeaderRules;

    public function authorize(): bool
    {
        $plan = $this->route('workoutPlan');

        return $plan instanceof WorkoutPlan
            ? $this->user()->can('update', $plan)
            : $this->user()->can('create', [WorkoutPlan::class, $this->route('member')]);
    }

    public function rules(): array
    {
        return [
            ...$this->headerRules(),
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.exercise_id' => ['required', 'integer', Rule::exists('exercises', 'id')],
            'items.*.day_no' => ['required', 'integer', 'min:1', 'max:7'],
            'items.*.sets' => ['nullable', 'integer', 'min:1', 'max:20'],
            'items.*.reps' => ['nullable', 'integer', 'min:1', 'max:200'],
            'items.*.duration_seconds' => ['nullable', 'integer', 'min:1', 'max:14400'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Mỗi bài cần số hiệp và số lần, hoặc thời lượng. */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('items') as $index => $item) {
                $reps = ! empty($item['sets']) && ! empty($item['reps']);

                if (! $reps && empty($item['duration_seconds'])) {
                    $validator->errors()->add("items.$index.sets", 'Nhập số hiệp và số lần, hoặc thời lượng.');
                }
            }
        }];
    }

    public function attributes(): array
    {
        return [
            ...$this->headerAttributes(),
            'items' => 'danh sách bài tập',
            'items.*.exercise_id' => 'bài tập',
            'items.*.day_no' => 'ngày tập',
            'items.*.sets' => 'số hiệp',
            'items.*.reps' => 'số lần',
            'items.*.duration_seconds' => 'thời lượng',
            'items.*.note' => 'ghi chú',
        ];
    }

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        return $this->validated('items');
    }
}
