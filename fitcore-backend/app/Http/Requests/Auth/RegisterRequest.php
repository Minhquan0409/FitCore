<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\AccountRules;
use Illuminate\Foundation\Http\FormRequest;

/** Chỉ nhận trường tài khoản; vai trò, trạng thái và mã hội viên do máy chủ quyết định. */
class RegisterRequest extends FormRequest
{
    public function rules(): array
    {
        return AccountRules::account(null);
    }

    public function attributes(): array
    {
        return AccountRules::attributes();
    }
}
