<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\AccountRules;
use Illuminate\Foundation\Http\FormRequest;

class ForgotPasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:255']];
    }

    public function attributes(): array
    {
        return AccountRules::attributes();
    }
}
