<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Enums\SubscriptionStatus;
use App\Http\Resources\SubscriptionResource;
use App\Models\Member;
use App\Services\SubscriptionService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Lịch sử gói của một hội viên, dùng chung cho Admin và chính hội viên. */
trait ListsSubscriptions
{
    private const SUBSCRIPTION_RELATIONS = ['payments.confirmer', 'payments.subscription', 'payments.latestLog.user', 'events.performer', 'gymClass'];

    private function subscriptionHistory(Member $member, SubscriptionService $service): AnonymousResourceCollection
    {
        $query = fn () => $member->subscriptions()->with(self::SUBSCRIPTION_RELATIONS)->withPtUsage();

        $subscriptions = $query()->orderByDesc('id')->paginate(10)->withQueryString();

        // Gym, PT và lớp bộ môn có thể cùng hiệu lực.
        $active = $query()->activeOn()->orderBy('end_date')->orderBy('id')->get();

        $suspended = $query()->where('status', SubscriptionStatus::Suspended)->orderBy('start_date')->first();

        $pending = $query()->where('status', SubscriptionStatus::Pending)->first();

        return SubscriptionResource::collection($subscriptions)->additional(['summary' => [
            'pending' => $pending ? new SubscriptionResource($pending) : null,
            'active' => SubscriptionResource::collection($active),
            'suspended' => $suspended ? new SubscriptionResource($suspended) : null,
            'next_type' => $service->nextType($member)->value,
        ]]);
    }
}
