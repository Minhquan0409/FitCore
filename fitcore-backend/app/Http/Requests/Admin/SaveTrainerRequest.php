<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\AccountRules;
use App\Models\Trainer;
use Illuminate\Foundation\Http\FormRequest;

/** Dùng cho cả thêm và sửa huấn luyện viên. */
class SaveTrainerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $trainer = $this->route('trainer');

        return $trainer
            ? $this->user()->can('update', $trainer)
            : $this->user()->can('create', Trainer::class);
    }

    public function rules(): array
    {
        return [
            ...AccountRules::account($this->route('trainer')?->user),
            'specialization' => ['nullable', 'string', 'max:255'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'],
            'bio' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return AccountRules::attributes() + [
            'specialization' => 'chuyên môn',
            'experience_years' => 'số năm kinh nghiệm',
            'bio' => 'giới thiệu',
        ];
    }
}
