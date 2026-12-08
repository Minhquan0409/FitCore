<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function reset(User $user, string $token, string $password = 'MatKhauMoi1')
    {
        return $this->postJson(route('api.auth.reset'), [
            'email' => $user->email,
            'token' => $token,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    public function test_reset_link_points_to_the_frontend(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson(route('api.auth.forgot'), ['email' => $user->email])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $mail = $notification->toMail($user);

            return str_starts_with($mail->actionUrl, config('app.frontend_url').'/reset-password?token=')
                && $mail->subject === 'Đặt lại mật khẩu FitCore';
        });
    }

    public function test_response_does_not_reveal_whether_the_email_exists(): void
    {
        Notification::fake();
        $active = User::factory()->create();
        $inactive = User::factory()->inactive()->create();

        $expected = $this->postJson(route('api.auth.forgot'), ['email' => $active->email])->json();

        $this->postJson(route('api.auth.forgot'), ['email' => 'khong-co@fitcore.test'])->assertOk()->assertExactJson($expected);
        $this->postJson(route('api.auth.forgot'), ['email' => $inactive->email])->assertOk()->assertExactJson($expected);
        Notification::assertNotSentTo($inactive, ResetPassword::class);
    }

    public function test_password_can_be_reset_only_once_with_a_token(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->reset($user, $token)->assertOk();

        $this->assertTrue(Hash::check('MatKhauMoi1', $user->refresh()->password));
        $this->reset($user, $token, 'MatKhauKhac2')->assertJsonValidationErrors(['email']);
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->travel(61)->minutes();

        $this->reset($user, $token)->assertJsonValidationErrors(['email' => 'hết hạn']);
        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_inactive_account_cannot_reset_password(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $user->forceFill(['status' => 'inactive'])->save();

        $this->reset($user, $token)->assertJsonValidationErrors(['email']);
    }

    public function test_weak_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->reset($user, Password::createToken($user), 'abcdefgh')
            ->assertJsonValidationErrors(['password' => 'chữ số']);
    }
}
