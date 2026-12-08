<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\ListsSubscriptions;
use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionResource;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class SubscriptionController extends Controller
{
    use ListsSubscriptions;

    public function __construct(private SubscriptionService $subscriptions) {}

    public function index(Member $member): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Subscription::class);

        return $this->subscriptionHistory($member, $this->subscriptions);
    }

    public function store(Request $request, Member $member): JsonResponse
    {
        Gate::authorize('create', Subscription::class);

        $data = $request->validate(
            ['membership_plan_id' => ['required', 'integer', 'exists:membership_plans,id']],
            attributes: ['membership_plan_id' => 'gói tập'],
        );

        $subscription = $this->subscriptions->register(
            $member,
            MembershipPlan::findOrFail($data['membership_plan_id']),
            $request->user(),
        );

        return (new SubscriptionResource($subscription->load(self::SUBSCRIPTION_RELATIONS)))
            ->response()->setStatusCode(201);
    }

    public function cancel(Request $request, Subscription $subscription): SubscriptionResource
    {
        Gate::authorize('cancel', $subscription);

        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:255']],
            attributes: ['reason' => 'lý do hủy'],
        );

        $subscription = $this->subscriptions->cancel($subscription, $data['reason'], $request->user());

        return new SubscriptionResource($subscription->load(self::SUBSCRIPTION_RELATIONS));
    }

    public function suspend(Request $request, Subscription $subscription): SubscriptionResource
    {
        Gate::authorize('suspend', $subscription);

        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:255']],
            attributes: ['reason' => 'lý do tạm ngưng'],
        );

        $subscription = $this->subscriptions->suspend($subscription, $data['reason'], $request->user());

        return new SubscriptionResource($subscription->load(self::SUBSCRIPTION_RELATIONS));
    }

    public function resume(Request $request, Subscription $subscription): SubscriptionResource
    {
        Gate::authorize('suspend', $subscription);

        $subscription = $this->subscriptions->resume($subscription, $request->user());

        return new SubscriptionResource($subscription->load(self::SUBSCRIPTION_RELATIONS));
    }
}
