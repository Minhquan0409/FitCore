<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\NutritionPlan;
use App\Models\User;
use App\Models\WorkoutPlan;
use App\Policies\CarePlanPolicy;
use App\Services\Ai\ChatProvider;
use App\Services\Ai\Providers\GeminiProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Nhà cung cấp AI của trợ lý chat chọn theo config; test thay bằng bản giả qua container.
        $this->app->bind(ChatProvider::class, fn () => match (config('ai.chat.provider')) {
            'gemini' => new GeminiProvider,
            default => throw new InvalidArgumentException('Nhà cung cấp AI không được hỗ trợ: '.config('ai.chat.provider')),
        });
    }

    public function boot(): void
    {
        // Hai loại kế hoạch có cùng quy tắc truy cập nên dùng chung một Policy.
        Gate::policy(WorkoutPlan::class, CarePlanPolicy::class);
        Gate::policy(NutritionPlan::class, CarePlanPolicy::class);

        // Báo cáo và thống kê toàn hệ thống chỉ dành cho Admin.
        Gate::define('view-reports', fn (User $user) => $user->hasRole(Role::Admin));
        // Nhật ký thao tác chứa thông tin cá nhân và IP nên chỉ Admin xem.
        Gate::define('view-audit-logs', fn (User $user) => $user->hasRole(Role::Admin));

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // Liên kết trong email trỏ về giao diện React, không phải API.
        $resetUrl = fn (User $user, string $token) => rtrim(config('app.frontend_url'), '/')
            .'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]);

        ResetPassword::toMailUsing(function (User $user, string $token) use ($resetUrl) {
            $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return (new MailMessage)
                ->subject('Đặt lại mật khẩu FitCore')
                ->greeting('Xin chào '.$user->name.',')
                ->line('Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản của bạn.')
                ->action('Đặt lại mật khẩu', $resetUrl($user, $token))
                ->line("Liên kết có hiệu lực trong {$minutes} phút.")
                ->line('Nếu bạn không yêu cầu, hãy bỏ qua email này.')
                ->salutation('FitCore');
        });
    }
}
