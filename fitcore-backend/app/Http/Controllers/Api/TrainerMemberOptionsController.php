<?php

namespace App\Http\Controllers\Api;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Toàn bộ hội viên đang được phân công cho huấn luyện viên (không phân trang), để chọn người nhận thông báo. */
class TrainerMemberOptionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $trainer = $request->user()->trainer ?? abort(404);

        $members = Member::query()
            ->with('user:id,name')
            ->whereHas('currentAssignment', fn ($query) => $query->where('trainer_id', $trainer->id))
            ->whereHas('user', fn ($query) => $query->where('status', AccountStatus::Active))
            ->orderBy('member_code')
            ->get();

        return response()->json(['data' => $members->map(fn (Member $member) => [
            'id' => $member->id,
            'member_code' => $member->member_code,
            'name' => $member->user->name,
        ])]);
    }
}
