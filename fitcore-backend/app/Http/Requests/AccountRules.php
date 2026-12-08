<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Quy tắc dùng chung cho các trường tài khoản.
 */
class AccountRules
{
    public static function name(): array
    {
        return ['required', 'string', 'max:100'];
    }

    public static function phone(): array
    {
        return ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 .()-]{8,19}$/'];
    }

    public static function email(?User $ignore = null): array
    {
        return ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($ignore)];
    }

    /** bcrypt chỉ dùng 72 byte đầu nên giới hạn độ dài. */
    public static function newPassword(): array
    {
        return ['string', 'max:72', 'confirmed', Password::defaults()];
    }

    /** Trường tài khoản khi tạo mới (existing = null, gồm cả tự đăng ký) hoặc sửa hội viên, huấn luyện viên. */
    public static function account(?User $existing): array
    {
        return [
            'name' => self::name(),
            'email' => self::email($existing),
            'phone' => self::phone(),
            'password' => [$existing ? 'nullable' : 'required', ...self::newPassword()],
        ];
    }

    public static function attributes(): array
    {
        return [
            'name' => 'họ tên',
            'email' => 'email',
            'phone' => 'số điện thoại',
            'password' => 'mật khẩu',
            'current_password' => 'mật khẩu hiện tại',
            'status' => 'trạng thái',
            'token' => 'mã đặt lại',
        ];
    }
}
