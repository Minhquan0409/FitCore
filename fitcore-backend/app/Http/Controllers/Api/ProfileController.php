<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;

/**
 * Luôn thao tác trên người đang đăng nhập; không nhận ID từ trình duyệt.
 */
class ProfileController extends Controller
{
    public function __construct(private AccountService $accounts) {}

    public function update(UpdateProfileRequest $request): UserResource
    {
        return new UserResource($this->accounts->update($request->user(), $request->validated()));
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        // Giữ phiên hiện tại, đăng xuất các thiết bị khác.
        $this->accounts->changeOwnPassword(
            $request->user(),
            $request->validated('password'),
            $request->hasSession() ? $request->session()->getId() : null,
        );

        return response()->json(['message' => 'Đã đổi mật khẩu.']);
    }
}
