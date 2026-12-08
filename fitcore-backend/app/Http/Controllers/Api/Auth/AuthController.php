<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Services\MemberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function __construct(private AuthService $auth) {}

    public function login(LoginRequest $request): UserResource
    {
        // Chỉ request từ giao diện (đúng Origin/Referer) mới có phiên cookie.
        abort_unless($request->hasSession(), 400, 'Chỉ hỗ trợ đăng nhập từ giao diện web.');

        $user = $this->auth->login($request->validated('email'), $request->validated('password'), $request->ip());

        $request->session()->regenerate();

        return new UserResource($user);
    }

    /** Đăng ký công khai chỉ tạo hội viên; đăng ký xong thì đăng nhập luôn. */
    public function register(RegisterRequest $request, MemberService $members): JsonResponse
    {
        // Kiểm tra trước khi tạo, để không sinh tài khoản khi không mở được phiên.
        abort_unless($request->hasSession(), 400, 'Chỉ hỗ trợ đăng ký từ giao diện web.');

        $user = $members->create($request->validated())->user;

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Đã đăng xuất.']);
    }
}
