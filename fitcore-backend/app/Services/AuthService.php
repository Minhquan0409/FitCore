<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public const MAX_ATTEMPTS = 5;

    /** @throws ValidationException */
    public function login(string $email, string $password, string $ip): User
    {
        $key = 'login|'.Str::transliterate(Str::lower($email).'|'.$ip);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->fail('Bạn đã thử quá nhiều lần. Vui lòng thử lại sau '.RateLimiter::availableIn($key).' giây.');
        }

        $guard = Auth::guard('web');

        if (! $guard->validate(['email' => $email, 'password' => $password])) {
            RateLimiter::hit($key);
            $this->fail('Email hoặc mật khẩu không đúng.');
        }

        /** @var User $user */
        $user = $guard->getLastAttempted();

        // Chỉ báo "bị khóa" khi mật khẩu đúng, để không lộ email nào tồn tại.
        if (! $user->isActive()) {
            $this->fail('Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.');
        }

        RateLimiter::clear($key);
        $guard->login($user);

        return $user;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['email' => $message]);
    }
}
