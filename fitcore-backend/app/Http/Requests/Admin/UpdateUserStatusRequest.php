<?php

namespace App\Http\Requests\Admin;

use App\Enums\AccountStatus;
use App\Http\Requests\AccountRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeStatus', $this->route('user'));
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(AccountStatus::class)]];
    }

    public function attributes(): array
    {
        return AccountRules::attributes();
    }
}
