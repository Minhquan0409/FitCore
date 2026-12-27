<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Chạy cùng scheduler: `php artisan schedule:work` khi phát triển, cron `schedule:run` mỗi phút khi triển khai.
Schedule::command('memberships:notify-expired')->dailyAt('00:10')->withoutOverlapping();
Schedule::command('chat:purge-history')->dailyAt('03:00')->withoutOverlapping();
// Chỉ để trình diễn: bật bằng GYM_DEMO_ATTENDANCE=true, không chạy ngoài môi trường local.
Schedule::command('demo:attendance')->everyFifteenMinutes()->withoutOverlapping()
    ->when(fn () => app()->isLocal() && config('gym.demo_attendance'));
