<?php

namespace App\Http\Requests\Chat;

use App\Services\Ai\QuickAnswers;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Một câu hỏi nhanh của hội viên: chỉ nhận khóa đã định nghĩa, không nhận nội dung tự do. */
class QuickAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Vai trò hội viên đã được middleware của route kiểm tra.
        return true;
    }

    public function rules(): array
    {
        return [
            'key' => ['required', 'string', Rule::in(array_keys(QuickAnswers::ACTIONS))],
        ];
    }

    public function attributes(): array
    {
        return ['key' => 'câu hỏi nhanh'];
    }
}
