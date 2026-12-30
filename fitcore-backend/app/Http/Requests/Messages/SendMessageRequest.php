<?php

namespace App\Http\Requests\Messages;

use Illuminate\Foundation\Http\FormRequest;

/** Một tin nhắn chat hỗ trợ, dùng chung cho hội viên và Admin. */
class SendMessageRequest extends FormRequest
{
    public const MAX_LENGTH = 2000;

    public function authorize(): bool
    {
        // Vai trò đã được middleware của route kiểm tra.
        return true;
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.self::MAX_LENGTH],
            'client_id' => ['required', 'string', 'max:36'],
        ];
    }

    public function attributes(): array
    {
        return ['body' => 'tin nhắn'];
    }
}
