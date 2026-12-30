<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Http\Resources\PtSessionResource;
use App\Models\Member;
use App\Models\Subscription;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Số buổi còn lại và lịch sử buổi PT của một hội viên. */
trait ListsPtSessions
{
    private const PT_RELATIONS = ['subscription', 'trainer.user', 'recorder', 'voider', 'appointment'];

    private function ptHistory(Member $member): AnonymousResourceCollection
    {
        $records = $member->ptRecords()
            ->with(self::PT_RELATIONS)
            ->orderByDesc('performed_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        // Gói có buổi PT đang hiệu lực, gồm cả gói đã dùng hết.
        $packages = $member->subscriptions()
            ->activeOn()
            ->whereNotNull('pt_sessions')
            ->withPtUsage()
            ->orderBy('end_date')
            ->orderBy('id')
            ->get()
            ->map(fn (Subscription $subscription) => [
                'id' => $subscription->id,
                'plan_name' => $subscription->plan_name,
                'total' => $subscription->pt_sessions,
                'used' => $subscription->ptUsed(),
                'remaining' => $subscription->pt_sessions - $subscription->ptUsed(),
                'end_date' => $subscription->end_date->toDateString(),
            ]);

        return PtSessionResource::collection($records)->additional([
            'member' => ['id' => $member->id, 'name' => $member->user->name, 'member_code' => $member->member_code],
            'balance' => ['remaining' => $packages->sum('remaining'), 'packages' => $packages->values()],
        ]);
    }
}
