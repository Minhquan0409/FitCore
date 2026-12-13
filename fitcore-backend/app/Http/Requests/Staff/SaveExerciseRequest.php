<?php

namespace App\Http\Requests\Staff;

use App\Enums\CatalogStatus;
use App\Models\Exercise;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Thêm bài tập (Admin, huấn luyện viên) hoặc sửa (chỉ Admin, gồm cả trạng thái). */
class SaveExerciseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $exercise = $this->route('exercise');

        return $exercise
            ? $this->user()->can('update', $exercise)
            : $this->user()->can('create', Exercise::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(Exercise::class)->ignore($this->route('exercise'))],
            'muscle_group' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:1000'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            // Chỉ khi sửa; bài tập mới luôn đang áp dụng.
            'status' => [$this->route('exercise') ? 'required' : 'prohibited', Rule::enum(CatalogStatus::class)],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'tên bài tập', 'muscle_group' => 'nhóm cơ', 'description' => 'mô tả', 'instructions' => 'hướng dẫn cách tập', 'status' => 'trạng thái'];
    }
}
