<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\PasswordResetService;
use Illuminate\Http\JsonResponse;

class PasswordResetController extends Controller
{
    public function __construct(private PasswordResetService $passwords) {}

    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $this->passwords->sendLink($request->validated('email'));

        return response()->json([
            'message' => 'Nếu email thuộc một tài khoản đang hoạt động, liên kết đặt lại mật khẩu đã được gửi.',
        ]);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $this->passwords->reset($request->validated());

        return response()->json(['message' => 'Đã đặt lại mật khẩu. Bạn có thể đăng nhập bằng mật khẩu mới.']);
    }
}
