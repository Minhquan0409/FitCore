<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;

/** Câu hỏi tự do gửi cho trợ lý AI. */
class AskChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Vai trò hội viên đã được middleware của route kiểm tra.
        return true;
    }

    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:'.config('ai.chat.max_question_length')],
        ];
    }

    public function attributes(): array
    {
        return ['message' => 'câu hỏi'];
    }
}
