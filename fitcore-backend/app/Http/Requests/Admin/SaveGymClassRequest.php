<?php

namespace App\Http\Requests\Admin;

use App\Enums\CatalogStatus;
use App\Models\GymClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Thêm và sửa bộ môn; chỉ khi sửa mới gửi được trạng thái. */
class SaveGymClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        $class = $this->route('gymClass');

        return $class
            ? $this->user()->can('update', $class)
            : $this->user()->can('create', GymClass::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(GymClass::class)->ignore($this->route('gymClass'))],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => [$this->route('gymClass') ? 'required' : 'prohibited', Rule::enum(CatalogStatus::class)],
            'teaching_fee' => ['nullable', 'required_with:on_time_bonus', 'integer', 'between:0,100000000'],
            'on_time_bonus' => ['nullable', 'required_with:teaching_fee', 'integer', 'between:0,100000000'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'tên bộ môn', 'description' => 'mô tả', 'status' => 'trạng thái', 'teaching_fee' => 'tiền dạy', 'on_time_bonus' => 'thưởng đúng giờ'];
    }
}
