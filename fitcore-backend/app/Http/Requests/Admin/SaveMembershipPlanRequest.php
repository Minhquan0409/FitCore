<?php

namespace App\Http\Requests\Admin;

use App\Enums\PlanCategory;
use App\Models\MembershipPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Dùng cho cả thêm và sửa gói tập; trạng thái đổi qua endpoint riêng. */
class SaveMembershipPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('plan');

        return $plan
            ? $this->user()->can('update', $plan)
            : $this->user()->can('create', MembershipPlan::class);
    }

    /** Đổi loại gói thì số buổi và lớp cũ phải được xóa, nên luôn đưa hai trường này vào dữ liệu. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'pt_sessions' => $this->input('pt_sessions'),
            'gym_class_id' => $this->input('gym_class_id'),
        ]);
    }

    public function rules(): array
    {
        $input = $this->input('category');
        $category = is_string($input) ? PlanCategory::tryFrom($input) : null;
        $hasSessions = $category?->hasPtSessions() ?? false;
        $isClass = $category === PlanCategory::GymClass;

        return [
            'code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9]+$/', Rule::unique(MembershipPlan::class)->ignore($this->route('plan'))],
            'name' => ['required', 'string', 'max:100', Rule::unique(MembershipPlan::class)->ignore($this->route('plan'))],
            'category' => ['required', Rule::enum(PlanCategory::class)],
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'pt_sessions' => $hasSessions ? ['required', 'integer', 'min:1', 'max:500'] : ['prohibited'],
            'gym_class_id' => $isClass ? ['required', 'integer', Rule::exists('gym_classes', 'id')] : ['prohibited'],
            // Khớp cột DECIMAL(12,2).
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'benefits' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** Trường không thuộc loại gói được ghi null để không giữ giá trị cũ. */
    public function validated($key = null, $default = null): mixed
    {
        return data_get(
            [...parent::validated(), 'pt_sessions' => $this->input('pt_sessions'), 'gym_class_id' => $this->input('gym_class_id')],
            $key,
            $default,
        );
    }

    public function attributes(): array
    {
        return [
            'code' => 'mã gói',
            'name' => 'tên gói',
            'category' => 'loại gói',
            'duration_days' => 'thời hạn (ngày)',
            'pt_sessions' => 'số buổi PT',
            'gym_class_id' => 'bộ môn',
            'price' => 'giá',
            'benefits' => 'quyền lợi',
            'description' => 'mô tả',
        ];
    }
}
