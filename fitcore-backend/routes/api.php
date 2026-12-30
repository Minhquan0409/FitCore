<?php

use App\Http\Controllers\Api\Admin\ActivityLogController;
use App\Http\Controllers\Api\Admin\AttendanceController;
use App\Http\Controllers\Api\Admin\ClassBookingController;
use App\Http\Controllers\Api\Admin\ClassSessionController;
use App\Http\Controllers\Api\Admin\ConversationController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\GymClassController;
use App\Http\Controllers\Api\Admin\MemberController;
use App\Http\Controllers\Api\Admin\MembershipPlanController;
use App\Http\Controllers\Api\Admin\PaymentController;
use App\Http\Controllers\Api\Admin\PayrollController;
use App\Http\Controllers\Api\Admin\PayrollSettingController;
use App\Http\Controllers\Api\Admin\ReportController;
use App\Http\Controllers\Api\Admin\SubscriptionController;
use App\Http\Controllers\Api\Admin\TrainerAttendanceController;
use App\Http\Controllers\Api\Admin\TrainerController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\PasswordResetController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\MyAttendanceController;
use App\Http\Controllers\Api\MyChatController;
use App\Http\Controllers\Api\MyClassBookingController;
use App\Http\Controllers\Api\MyClassSessionController;
use App\Http\Controllers\Api\MyDashboardController;
use App\Http\Controllers\Api\MyMembershipController;
use App\Http\Controllers\Api\MyNutritionPlanController;
use App\Http\Controllers\Api\MyProgressController;
use App\Http\Controllers\Api\MyPtAppointmentController;
use App\Http\Controllers\Api\Admin\PtScheduleController;
use App\Http\Controllers\Api\MyPtScheduleController;
use App\Http\Controllers\Api\MyPtSessionController;
use App\Http\Controllers\Api\MyPurchaseController;
use App\Http\Controllers\Api\MySupportMessageController;
use App\Http\Controllers\Api\MyWorkoutItemController;
use App\Http\Controllers\Api\MyWorkoutPlanController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentReceiptController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PtSessionController;
use App\Http\Controllers\Api\Staff\ClassSessionBookingController;
use App\Http\Controllers\Api\Staff\ExerciseController;
use App\Http\Controllers\Api\Staff\MemberController as StaffMemberController;
use App\Http\Controllers\Api\Staff\NutritionPlanController;
use App\Http\Controllers\Api\Staff\ProgressController;
use App\Http\Controllers\Api\Staff\PtAppointmentController;
use App\Http\Controllers\Api\Staff\WorkoutPlanController;
use App\Http\Controllers\Api\TodayClassSessionController;
use App\Http\Controllers\Api\TrainerClassSessionController;
use App\Http\Controllers\Api\TrainerDashboardController;
use App\Http\Controllers\Api\TrainerMemberController;
use App\Http\Controllers\Api\TrainerMemberOptionsController;
use App\Http\Controllers\Api\TrainerPayslipController;
use Illuminate\Support\Facades\Route;

Route::get('/meta', MetaController::class)->name('api.meta');
// Trang chủ công khai cho khách; chỉ gồm thông tin giới thiệu phòng tập.
Route::get('/home', HomeController::class)->middleware('throttle:60,1,home')->name('api.home');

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

    // Buổi học hôm nay của mọi vai trò; phạm vi theo vai trò nằm trong controller.
    Route::get('/class-sessions/today', TodayClassSessionController::class)->middleware('role:admin,trainer,member')->name('class-sessions.today');

    // Phiếu thu; Policy giới hạn hội viên ở giao dịch của mình.
    Route::get('/payments/{payment}/receipt', PaymentReceiptController::class)->middleware('role:admin,member')->name('payments.receipt');

    // Thông báo của chính người đăng nhập, mọi vai trò.
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::get('/unread-count', [NotificationController::class, 'unreadCount'])->name('unread-count');
        Route::post('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
        Route::post('/{notification}/read', [NotificationController::class, 'read'])->name('read');
    });

    Route::post('/announcements', AnnouncementController::class)
        ->middleware(['role:admin,trainer', 'throttle:10,1,announcement'])
        ->name('announcements.store');

    Route::prefix('my')->name('my.')->middleware('role:member')->group(function () {
        Route::get('/dashboard', MyDashboardController::class)->name('dashboard');
        // Trợ lý chat. Câu hỏi nhanh lấy thẳng từ database; câu hỏi tự do (messages) gọi dịch vụ AI,
        // cần hội viên đồng ý trước và còn hạn mức (ChatLimiter).
        Route::get('/chat/status', [MyChatController::class, 'status'])->name('chat.status');
        Route::get('/chat/quick-actions', [MyChatController::class, 'quickActions'])->name('chat.quick-actions');
        Route::post('/chat/quick', [MyChatController::class, 'quick'])->middleware('throttle:60,1,chat-quick')->name('chat.quick');
        Route::put('/chat/consent', [MyChatController::class, 'giveConsent'])->middleware('throttle:10,1,chat-consent')->name('chat.consent');
        Route::delete('/chat/consent', [MyChatController::class, 'withdrawConsent'])->middleware('throttle:10,1,chat-consent')->name('chat.consent.withdraw');
        Route::get('/chat/history', [MyChatController::class, 'history'])->name('chat.history');
        Route::post('/chat/messages', [MyChatController::class, 'ask'])->middleware('throttle:20,1,chat-ask')->name('chat.ask');
        // Chat hỗ trợ với Admin (khác trợ lý chat AI ở trên).
        Route::get('/messages', [MySupportMessageController::class, 'index'])->name('messages.index');
        Route::get('/messages/unread-count', [MySupportMessageController::class, 'unreadCount'])->name('messages.unread-count');
        Route::post('/messages', [MySupportMessageController::class, 'store'])->middleware('throttle:30,1,message')->name('messages.store');
        Route::post('/messages/read', [MySupportMessageController::class, 'read'])->name('messages.read');
        Route::get('/class-sessions', [MyClassSessionController::class, 'index'])->name('class-sessions.index');
        Route::get('/class-bookings', [MyClassBookingController::class, 'index'])->name('class-bookings.index');
        Route::middleware('throttle:30,1,booking')->group(function () {
            Route::post('/class-sessions/{session}/bookings', [MyClassSessionController::class, 'book'])->name('class-sessions.book');
            Route::post('/class-bookings/{booking}/cancel', [MyClassBookingController::class, 'cancel'])->name('class-bookings.cancel');
        });
        Route::get('/subscriptions', [MyMembershipController::class, 'subscriptions'])->name('subscriptions');
        Route::get('/payments', [MyMembershipController::class, 'payments'])->name('payments');
        Route::get('/plans', [MyPurchaseController::class, 'plans'])->name('plans');
        Route::get('/attendances', MyAttendanceController::class)->name('attendances');
        Route::get('/pt-sessions', MyPtSessionController::class)->name('pt-sessions');
        Route::get('/pt-appointments', [MyPtAppointmentController::class, 'index'])->name('pt-appointments');
        Route::post('/pt-appointments/{appointment}/report-absence', [MyPtAppointmentController::class, 'reportAbsence'])
            ->middleware('throttle:20,1,pt-absence')->name('pt-appointments.report-absence');
        Route::get('/pt-schedule', [MyPtScheduleController::class, 'show'])->name('pt-schedule.show');
        Route::middleware('throttle:30,1,pt-schedule')->group(function () {
            Route::post('/pt-schedule/preview', [MyPtScheduleController::class, 'preview'])->name('pt-schedule.preview');
            Route::post('/pt-schedule', [MyPtScheduleController::class, 'store'])->name('pt-schedule.store');
            Route::post('/pt-schedule/{schedule}/withdraw', [MyPtScheduleController::class, 'withdraw'])->name('pt-schedule.withdraw');
        });
        Route::get('/workout-plans', MyWorkoutPlanController::class)->name('workout-plans');
        Route::patch('/workout-items/{item}/completion', MyWorkoutItemController::class)->name('workout-items.completion');
        Route::get('/nutrition-plans', MyNutritionPlanController::class)->name('nutrition-plans');
        Route::get('/progress', [MyProgressController::class, 'index'])->name('progress.index');
        Route::post('/progress', [MyProgressController::class, 'store'])->middleware('throttle:60,1,progress')->name('progress.store');

        Route::middleware('throttle:30,1,purchase')->group(function () {
            Route::post('/subscriptions', [MyPurchaseController::class, 'store'])->name('subscriptions.store');
            Route::post('/subscriptions/{subscription}/cancel', [MyPurchaseController::class, 'cancel'])->name('subscriptions.cancel');
            Route::post('/subscriptions/{subscription}/pay', [MyPurchaseController::class, 'pay'])->name('subscriptions.pay');
            Route::post('/subscriptions/{subscription}/bank-transfer', [MyPurchaseController::class, 'bankTransfer'])->name('subscriptions.bank-transfer');
        });
    });

    // Admin và huấn luyện viên dùng chung; Policy giới hạn huấn luyện viên ở hội viên được phân công.
    Route::prefix('staff')->name('staff.')->middleware('role:admin,trainer')->group(function () {
        Route::get('/exercises', [ExerciseController::class, 'index'])->name('exercises.index');
        Route::get('/exercises/options', [ExerciseController::class, 'options'])->name('exercises.options');
        Route::post('/exercises', [ExerciseController::class, 'store'])->name('exercises.store');
        Route::put('/exercises/{exercise}', [ExerciseController::class, 'update'])->name('exercises.update');

        Route::get('/class-sessions/{session}/bookings', [ClassSessionBookingController::class, 'index'])->name('class-sessions.bookings');

        Route::get('/pt-members', [PtAppointmentController::class, 'members'])->name('pt-members');
        Route::get('/pt-appointments', [PtAppointmentController::class, 'index'])->name('pt-appointments.index');
        Route::post('/pt-appointments', [PtAppointmentController::class, 'store'])->name('pt-appointments.store');
        Route::post('/pt-appointments/{appointment}/complete', [PtAppointmentController::class, 'complete'])->name('pt-appointments.complete');
        Route::post('/pt-appointments/{appointment}/absent', [PtAppointmentController::class, 'absent'])->name('pt-appointments.absent');
        Route::post('/pt-appointments/{appointment}/cancel', [PtAppointmentController::class, 'cancel'])->name('pt-appointments.cancel');

        Route::get('/members/{member}', [StaffMemberController::class, 'show'])->name('members.show');

        Route::get('/members/{member}/workout-plans', [WorkoutPlanController::class, 'index'])->name('members.workout-plans.index');
        Route::post('/members/{member}/workout-plans', [WorkoutPlanController::class, 'store'])->name('members.workout-plans.store');
        Route::put('/workout-plans/{workoutPlan}', [WorkoutPlanController::class, 'update'])->name('workout-plans.update');
        Route::patch('/workout-plans/{workoutPlan}/status', [WorkoutPlanController::class, 'updateStatus'])->name('workout-plans.status');

        Route::get('/members/{member}/nutrition-plans', [NutritionPlanController::class, 'index'])->name('members.nutrition-plans.index');
        Route::post('/members/{member}/nutrition-plans', [NutritionPlanController::class, 'store'])->name('members.nutrition-plans.store');
        Route::put('/nutrition-plans/{nutritionPlan}', [NutritionPlanController::class, 'update'])->name('nutrition-plans.update');
        Route::patch('/nutrition-plans/{nutritionPlan}/status', [NutritionPlanController::class, 'updateStatus'])->name('nutrition-plans.status');

        Route::get('/members/{member}/progress', [ProgressController::class, 'index'])->name('members.progress.index');
        Route::post('/members/{member}/progress', [ProgressController::class, 'store'])->name('members.progress.store');
        Route::put('/progress/{progressRecord}', [ProgressController::class, 'update'])->name('progress.update');
        Route::delete('/progress/{progressRecord}', [ProgressController::class, 'destroy'])->name('progress.destroy');
    });

    Route::prefix('trainer')->name('trainer.')->middleware('role:trainer')->group(function () {
        Route::get('/dashboard', TrainerDashboardController::class)->name('dashboard');
        Route::get('/members', TrainerMemberController::class)->name('members.index');
        Route::get('/members/options', TrainerMemberOptionsController::class)->name('members.options');
        Route::get('/class-sessions', TrainerClassSessionController::class)->name('class-sessions.index');
        Route::get('/members/{member}/pt-sessions', [PtSessionController::class, 'index'])->name('members.pt-sessions.index');
        Route::post('/members/{member}/pt-sessions', [PtSessionController::class, 'store'])->name('members.pt-sessions.store');
        Route::get('/payslips', [TrainerPayslipController::class, 'index'])->name('payslips.index');
        Route::get('/payslips/{payroll}', [TrainerPayslipController::class, 'show'])->whereNumber('payroll')->name('payslips.show');
    });

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');

        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/activity-logs', ActivityLogController::class)->name('activity-logs.index');

        Route::post('/pt-appointments/{appointment}/substitute', [PtAppointmentController::class, 'substitute'])->name('pt-appointments.substitute');
        Route::get('/pt-schedules', [PtScheduleController::class, 'index'])->name('pt-schedules.index');
        Route::get('/pt-schedules/{schedule}/preview', [PtScheduleController::class, 'preview'])->name('pt-schedules.preview');
        Route::post('/pt-schedules/{schedule}/approve', [PtScheduleController::class, 'approve'])->name('pt-schedules.approve');
        Route::post('/pt-schedules/{schedule}/reject', [PtScheduleController::class, 'reject'])->name('pt-schedules.reject');

        Route::get('/conversations', [ConversationController::class, 'index'])->name('conversations.index');
        Route::get('/conversations/unread-count', [ConversationController::class, 'unreadCount'])->name('conversations.unread-count');
        Route::get('/members/{member}/messages', [ConversationController::class, 'messages'])->name('members.messages.index');
        Route::post('/members/{member}/messages', [ConversationController::class, 'store'])->middleware('throttle:60,1,message')->name('members.messages.store');
        Route::post('/members/{member}/messages/read', [ConversationController::class, 'read'])->name('members.messages.read');

        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/revenue', [ReportController::class, 'revenue'])->name('revenue');
            Route::get('/members', [ReportController::class, 'members'])->name('members');
            Route::get('/attendance', [ReportController::class, 'attendance'])->name('attendance');
            Route::get('/trainers', [ReportController::class, 'trainers'])->name('trainers');
            Route::get('/classes', [ReportController::class, 'classes'])->name('classes');
            Route::get('/retention', [ReportController::class, 'retention'])->name('retention');
            Route::get('/retention/at-risk', [ReportController::class, 'atRisk'])->name('retention.at-risk');
        });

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
        Route::get('/gym-classes', [GymClassController::class, 'index'])->name('gym-classes.index');
        Route::post('/gym-classes', [GymClassController::class, 'store'])->name('gym-classes.store');
        Route::put('/gym-classes/{gymClass}', [GymClassController::class, 'update'])->name('gym-classes.update');

        Route::get('/class-sessions', [ClassSessionController::class, 'index'])->name('class-sessions.index');
        Route::post('/class-sessions', [ClassSessionController::class, 'store'])->name('class-sessions.store');
        Route::put('/class-sessions/{session}', [ClassSessionController::class, 'update'])->name('class-sessions.update');
        Route::post('/class-sessions/{session}/cancel', [ClassSessionController::class, 'cancel'])->name('class-sessions.cancel');
        Route::patch('/class-sessions/{session}/pay', [ClassSessionController::class, 'markPay'])->name('class-sessions.pay');
        Route::post('/class-bookings/{booking}/cancel', [ClassBookingController::class, 'cancel'])->name('class-bookings.cancel');

        Route::get('/trainer-attendances', [TrainerAttendanceController::class, 'index'])->name('trainer-attendances.index');
        Route::post('/trainer-attendances/mark-day', [TrainerAttendanceController::class, 'markDay'])->name('trainer-attendances.mark-day');
        Route::put('/trainer-attendances/{trainer}', [TrainerAttendanceController::class, 'save'])->name('trainer-attendances.save');
        Route::get('/payroll-settings', [PayrollSettingController::class, 'show'])->name('payroll-settings.show');
        Route::put('/payroll-settings', [PayrollSettingController::class, 'update'])->name('payroll-settings.update');
        Route::prefix('payrolls')->name('payrolls.')->group(function () {
            Route::get('/', [PayrollController::class, 'index'])->name('index');
            Route::post('/', [PayrollController::class, 'store'])->name('store');
            Route::get('/{payroll}', [PayrollController::class, 'show'])->name('show');
            Route::patch('/{payroll}', [PayrollController::class, 'update'])->name('update');
            Route::get('/{payroll}/items/{trainer}', [PayrollController::class, 'lines'])->name('items.lines');
            Route::post('/{payroll}/approve', [PayrollController::class, 'approve'])->name('approve');
        });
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
