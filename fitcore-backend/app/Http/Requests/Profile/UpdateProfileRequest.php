<?php

namespace App\Http\Requests\Profile;

use App\Http\Requests\AccountRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => AccountRules::name(),
            'phone' => AccountRules::phone(),
        ];
    }

    public function attributes(): array
    {
        return AccountRules::attributes();
    }
}
