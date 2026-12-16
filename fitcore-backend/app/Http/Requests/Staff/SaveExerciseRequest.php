<?php

namespace App\Http\Requests\Staff;

use App\Enums\CatalogStatus;
use App\Models\Exercise;
use App\Support\YouTube;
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

    /** Mọi dạng link YouTube hợp lệ được đưa về một dạng trước khi kiểm tra và lưu. */
    protected function prepareForValidation(): void
    {
        $url = $this->input('video_url');

        if (is_string($url) && $id = YouTube::videoId($url)) {
            $this->merge(['video_url' => YouTube::watchUrl($id)]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(Exercise::class)->ignore($this->route('exercise'))],
            'muscle_group' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:1000'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'video_url' => ['nullable', 'string', 'regex:'.YouTube::WATCH_URL_PATTERN],
            // Chỉ khi sửa; bài tập mới luôn đang áp dụng.
            'status' => [$this->route('exercise') ? 'required' : 'prohibited', Rule::enum(CatalogStatus::class)],
        ];
    }

    public function messages(): array
    {
        return ['video_url.regex' => 'Link video phải là link một video YouTube, ví dụ https://www.youtube.com/watch?v=…'];
    }

    public function attributes(): array
    {
        return ['name' => 'tên bài tập', 'muscle_group' => 'nhóm cơ', 'description' => 'mô tả', 'instructions' => 'hướng dẫn cách tập', 'video_url' => 'link video', 'status' => 'trạng thái'];
    }
}
