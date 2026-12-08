<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Hội viên đang được phân công cho huấn luyện viên đăng nhập, kèm số buổi PT còn lại. */
class TrainerMemberController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $trainer = $request->user()->trainer ?? abort(404);

        $members = Member::query()
            ->whereHas('currentAssignment', fn ($query) => $query->where('trainer_id', $trainer->id))
            ->with(['user', 'subscriptions' => fn ($query) => $query->activeOn()->whereNotNull('pt_sessions')->withPtUsage()])
            ->orderBy('member_code')
            ->paginate(10)
            ->through(fn (Member $member) => [
                'id' => $member->id,
                'member_code' => $member->member_code,
                'name' => $member->user->name,
                'phone' => $member->user->phone,
                'pt_remaining' => $member->subscriptions->sum(fn ($subscription) => $subscription->pt_sessions - $subscription->ptUsed()),
            ]);

        return response()->json([
            'data' => $members->items(),
            'meta' => ['current_page' => $members->currentPage(), 'last_page' => $members->lastPage(), 'total' => $members->total()],
        ]);
    }
}
