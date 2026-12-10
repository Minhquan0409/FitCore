<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Thông tin tối thiểu của hội viên để làm tiêu đề các màn hình chăm sóc; không trả liên hệ cá nhân. */
class MemberController extends Controller
{
    public function show(Member $member): JsonResponse
    {
        Gate::authorize('view', $member);

        $member->load('user', 'currentAssignment.trainer.user');

        return response()->json(['data' => [
            'id' => $member->id,
            'member_code' => $member->member_code,
            'name' => $member->user->name,
            'active' => $member->user->isActive(),
            'trainer_name' => $member->currentAssignment?->trainer->user->name,
        ]]);
    }
}
