<?php

// Tiến trình phụ của ConcurrencyTest: gọi một nghiệp vụ trên kết nối database riêng.

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\ClassBookingService;
use App\Services\PaymentService;
use App\Services\PtSessionService;
use App\Services\SubscriptionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with((string) config('database.connections.'.config('database.default').'.database'), '_test')) {
    fwrite(STDERR, 'Chỉ chạy trên database kết thúc bằng "_test".');
    exit(1);
}

[, $action, $actorId, $targetId] = $argv;
$actor = User::findOrFail($actorId);

[$model, $run] = match ($action) {
    'confirm' => [Payment::class, fn (Payment $payment) => app(PaymentService::class)->confirm($payment, $actor)],
    'register' => [Member::class, fn (Member $member) => app(SubscriptionService::class)->register($member, MembershipPlan::firstOrFail(), $actor)],
    'check-in' => [Member::class, fn (Member $member) => app(AttendanceService::class)->checkIn($member, $actor)],
    'check-out' => [Attendance::class, fn (Attendance $attendance) => app(AttendanceService::class)->checkOut($attendance)],
    // Buổi học duy nhất trong database test; mỗi tiến trình đặt cho một hội viên.
    'book-class' => [Member::class, fn (Member $member) => app(ClassBookingService::class)->book($member, ClassSession::firstOrFail(), $actor)],
    'pt-session' => [Member::class, fn (Member $member) => app(PtSessionService::class)->record($member, $actor, Str::random(32))],
};
$target = $model::findOrFail($targetId);

echo "ready\n";

try {
    $run($target);
    echo 'ok';
} catch (ValidationException) {
    echo 'rejected';
}
