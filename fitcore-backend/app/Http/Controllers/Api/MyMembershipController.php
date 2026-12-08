<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsSubscriptions;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\Member;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Gói tập và thanh toán của chính hội viên đang đăng nhập; không nhận ID từ trình duyệt.
 */
class MyMembershipController extends Controller
{
    use ListsSubscriptions;

    public function subscriptions(Request $request, SubscriptionService $service): AnonymousResourceCollection
    {
        return $this->subscriptionHistory($this->member($request), $service);
    }

    public function payments(Request $request): AnonymousResourceCollection
    {
        $payments = $this->member($request)->payments()
            ->with(['subscription', 'latestLog'])
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return PaymentResource::collection($payments);
    }

    private function member(Request $request): Member
    {
        return $request->user()->member ?? abort(404);
    }
}
