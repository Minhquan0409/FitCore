<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\AccountRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('user'));
    }

    public function rules(): array
    {
        // Đổi mật khẩu của chính mình phải đi qua hồ sơ cá nhân (có kiểm tra mật khẩu hiện tại).
        $password = $this->user()->is($this->route('user'))
            ? ['prohibited']
            : ['nullable', ...AccountRules::newPassword()];

        return [
            'name' => AccountRules::name(),
            'email' => AccountRules::email($this->route('user')),
            'phone' => AccountRules::phone(),
            'password' => $password,
        ];
    }

    public function messages(): array
    {
        return ['password.prohibited' => 'Hãy đổi mật khẩu của bạn tại trang Hồ sơ cá nhân.'];
    }

    public function attributes(): array
    {
        return AccountRules::attributes();
    }
}
