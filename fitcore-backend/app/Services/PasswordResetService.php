<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Đặt lại mật khẩu bằng Password Broker của Laravel, chỉ cho tài khoản đang hoạt động.
 */
class PasswordResetService
{
    public function __construct(private SessionRevoker $sessions, private ActivityLogger $activity) {}

    public function sendLink(string $email): void
    {
        // Không trả kết quả ra ngoài để người gọi không dò được email nào tồn tại.
        Password::sendResetLink(['email' => $email, 'status' => AccountStatus::Active->value]);
    }

    /**
     * @param  array{email: string, token: string, password: string}  $data
     *
     * @throws ValidationException
     */
    public function reset(array $data): void
    {
        $result = Password::reset(
            $data + ['status' => AccountStatus::Active->value],
            function (User $user, string $password) {
                $user->forceFill(['password' => $password])->save();
                $this->sessions->revoke($user);
                $this->activity->record('user.password_reset', $user, actor: $user);

                event(new PasswordReset($user));
            },
        );

        if ($result !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.',
            ]);
        }
    }
}
