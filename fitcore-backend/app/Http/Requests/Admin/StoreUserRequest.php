<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\AccountRules;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    public function rules(): array
    {
        return [
            'name' => AccountRules::name(),
            'email' => AccountRules::email(),
            'phone' => AccountRules::phone(),
            'password' => ['required', ...AccountRules::newPassword()],
        ];
    }

    public function attributes(): array
    {
        return AccountRules::attributes();
    }
}
