<?php

use App\Http\Controllers\Api\Admin\AttendanceController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\MemberController;
use App\Http\Controllers\Api\Admin\MembershipPlanController;
use App\Http\Controllers\Api\Admin\PaymentController;
use App\Http\Controllers\Api\Admin\SubscriptionController;
use App\Http\Controllers\Api\Admin\TrainerController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\PasswordResetController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\MyAttendanceController;
use App\Http\Controllers\Api\MyMembershipController;
use App\Http\Controllers\Api\MyPtSessionController;
use App\Http\Controllers\Api\MyPurchaseController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PtSessionController;
use App\Http\Controllers\Api\TrainerMemberController;
use Illuminate\Support\Facades\Route;

Route::get('/meta', MetaController::class)->name('api.meta');

Route::prefix('auth')->name('api.auth.')->group(function () {
    // Giới hạn theo IP ở đây; giới hạn theo email + IP nằm trong AuthService.
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1,login')->name('login');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1,register')->name('register');
    Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:6,1,forgot')->name('forgot');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:6,1,reset')->name('reset');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->middleware('active')->name('me');
    });
});

Route::middleware(['auth:sanctum', 'active'])->name('api.')->group(function () {
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1,password')
        ->name('profile.password');

    Route::prefix('my')->name('my.')->middleware('role:member')->group(function () {
        Route::get('/subscriptions', [MyMembershipController::class, 'subscriptions'])->name('subscriptions');
        Route::get('/payments', [MyMembershipController::class, 'payments'])->name('payments');
        Route::get('/plans', [MyPurchaseController::class, 'plans'])->name('plans');
        Route::get('/attendances', MyAttendanceController::class)->name('attendances');
        Route::get('/pt-sessions', MyPtSessionController::class)->name('pt-sessions');

        Route::middleware('throttle:30,1,purchase')->group(function () {
            Route::post('/subscriptions', [MyPurchaseController::class, 'store'])->name('subscriptions.store');
            Route::post('/subscriptions/{subscription}/cancel', [MyPurchaseController::class, 'cancel'])->name('subscriptions.cancel');
            Route::post('/subscriptions/{subscription}/pay', [MyPurchaseController::class, 'pay'])->name('subscriptions.pay');
            Route::post('/subscriptions/{subscription}/bank-transfer', [MyPurchaseController::class, 'bankTransfer'])->name('subscriptions.bank-transfer');
        });
    });

    Route::prefix('trainer')->name('trainer.')->middleware('role:trainer')->group(function () {
        Route::get('/members', TrainerMemberController::class)->name('members.index');
        Route::get('/members/{member}/pt-sessions', [PtSessionController::class, 'index'])->name('members.pt-sessions.index');
        Route::post('/members/{member}/pt-sessions', [PtSessionController::class, 'store'])->name('members.pt-sessions.store');
    });

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');

        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        // Ngừng hoạt động hội viên, huấn luyện viên dùng chung route trạng thái tài khoản ở trên.
        Route::get('/members', [MemberController::class, 'index'])->name('members.index');
        Route::post('/members', [MemberController::class, 'store'])->name('members.store');
        Route::get('/members/{member}', [MemberController::class, 'show'])->name('members.show');
        Route::put('/members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::post('/members/{member}/trainer', [MemberController::class, 'assignTrainer'])->name('members.trainer.assign');
        Route::delete('/members/{member}/trainer', [MemberController::class, 'endAssignment'])->name('members.trainer.end');

        Route::get('/trainers', [TrainerController::class, 'index'])->name('trainers.index');
        Route::get('/trainers/options', [TrainerController::class, 'options'])->name('trainers.options');
        Route::post('/trainers', [TrainerController::class, 'store'])->name('trainers.store');
        Route::get('/trainers/{trainer}', [TrainerController::class, 'show'])->name('trainers.show');
        Route::put('/trainers/{trainer}', [TrainerController::class, 'update'])->name('trainers.update');

        Route::get('/members/{member}/subscriptions', [SubscriptionController::class, 'index'])->name('members.subscriptions.index');
        Route::post('/members/{member}/subscriptions', [SubscriptionController::class, 'store'])->name('members.subscriptions.store');
        Route::post('/subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');
        Route::post('/subscriptions/{subscription}/suspend', [SubscriptionController::class, 'suspend'])->name('subscriptions.suspend');
        Route::post('/subscriptions/{subscription}/resume', [SubscriptionController::class, 'resume'])->name('subscriptions.resume');
        Route::post('/subscriptions/{subscription}/payments', [PaymentController::class, 'store'])->name('subscriptions.payments.store');

        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('/payments/{payment}/confirm', [PaymentController::class, 'confirm'])->name('payments.confirm');
        Route::post('/payments/{payment}/close', [PaymentController::class, 'close'])->name('payments.close');
        Route::post('/payments/{payment}/refund', [PaymentController::class, 'refund'])->name('payments.refund');

        Route::get('/attendances', [AttendanceController::class, 'index'])->name('attendances.index');
        Route::post('/members/{member}/attendances', [AttendanceController::class, 'store'])->name('members.attendances.store');
        Route::post('/attendances/{attendance}/check-out', [AttendanceController::class, 'checkOut'])->name('attendances.check-out');
        Route::patch('/attendances/{attendance}', [AttendanceController::class, 'correct'])->name('attendances.correct');

        Route::get('/members/{member}/pt-sessions', [PtSessionController::class, 'index'])->name('members.pt-sessions.index');
        Route::post('/members/{member}/pt-sessions', [PtSessionController::class, 'store'])->name('members.pt-sessions.store');
        Route::post('/pt-sessions/{record}/void', [PtSessionController::class, 'void'])->name('pt-sessions.void');

        Route::get('/gym-classes/options', [MembershipPlanController::class, 'classOptions'])->name('gym-classes.options');
        Route::get('/membership-plans', [MembershipPlanController::class, 'index'])->name('plans.index');
        Route::get('/membership-plans/options', [MembershipPlanController::class, 'options'])->name('plans.options');
        Route::post('/membership-plans', [MembershipPlanController::class, 'store'])->name('plans.store');
        Route::put('/membership-plans/{plan}', [MembershipPlanController::class, 'update'])->name('plans.update');
        Route::patch('/membership-plans/{plan}/status', [MembershipPlanController::class, 'updateStatus'])->name('plans.status');
    });
});

if (app()->environment(['local', 'testing'])) {
    require __DIR__.'/ui.php';
}
