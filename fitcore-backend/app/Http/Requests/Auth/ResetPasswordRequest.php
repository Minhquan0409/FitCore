<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\AccountRules;
use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', ...AccountRules::newPassword()],
        ];
    }

    public function attributes(): array
    {
        return AccountRules::attributes();
    }
}
