<?php

namespace App\Http\Requests\Profile;

use App\Http\Requests\AccountRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', ...AccountRules::newPassword(), 'different:current_password'],
        ];
    }

    public function attributes(): array
    {
        return AccountRules::attributes();
    }
}
