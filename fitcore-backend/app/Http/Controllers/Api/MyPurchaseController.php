<?php

namespace App\Http\Controllers\Api;

use App\Enums\CatalogStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PlanCategory;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Concerns\FormatsEnum;
use App\Http\Resources\MembershipPlanResource;
use App\Http\Resources\PaymentResource;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Subscription;
use App\Services\Payments\PaymentFactory;
use App\Services\PaymentService;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Hội viên tự mua gói. Chủ đơn luôn là người đang đăng nhập; giá do máy chủ quyết định.
 */
class MyPurchaseController extends Controller
{
    use FormatsEnum;

    /** Gói đang bán và các cách thanh toán đang mở. */
    public function plans(Request $request, PaymentFactory $methods, SubscriptionService $subscriptions): JsonResponse
    {
        $bank = config('payments.bank');
        $comboStart = $subscriptions->nextStartDate($this->member($request)->id, PlanCategory::Combo, null);

        return response()->json([
            'data' => MembershipPlanResource::collection(
                MembershipPlan::query()->with('gymClass')->where('status', CatalogStatus::Active)->catalogOrder()->get(),
            ),
            'methods' => [
                'online' => config('payments.simulation') ? array_map($this->option(...), $methods->onlineMethods()) : [],
                'bank_transfer' => collect($bank)->every(fn ($value) => filled($value)) ? $bank : null,
            ],
            // Combo phải chờ gói Gym/Combo hiện tại hết hạn; null nghĩa là dùng được ngay.
            'combo_starts_on' => $comboStart->isAfter(today()) ? $comboStart->toDateString() : null,
        ]);
    }

    public function store(Request $request, SubscriptionService $subscriptions): JsonResponse
    {
        $data = $request->validate(
            ['membership_plan_id' => ['required', 'integer', 'exists:membership_plans,id']],
            attributes: ['membership_plan_id' => 'gói tập'],
        );

        $subscription = $subscriptions->register(
            $this->member($request),
            MembershipPlan::findOrFail($data['membership_plan_id']),
            $request->user(),
        );

        return response()->json(['data' => ['id' => $subscription->id]], 201);
    }

    /** Bỏ đơn chưa trả. Đã báo chuyển khoản thì phải để quầy xử lý vì tiền có thể đã đi. */
    public function cancel(Request $request, Subscription $subscription, SubscriptionService $subscriptions): JsonResponse
    {
        Gate::authorize('purchase', $subscription);

        $waiting = $subscription->payments()->where('status', PaymentStatus::Pending)->exists();

        if ($subscription->status !== SubscriptionStatus::Pending || $waiting) {
            throw ValidationException::withMessages([
                'subscription' => 'Đơn này không tự hủy được, vui lòng liên hệ quầy.',
            ]);
        }

        $subscriptions->cancel($subscription, 'Hội viên hủy đơn mua', $request->user());

        return response()->json(['message' => 'Đã hủy đơn.']);
    }

    public function pay(Request $request, Subscription $subscription, PaymentService $payments, PaymentFactory $methods): PaymentResource
    {
        Gate::authorize('purchase', $subscription);

        $data = $request->validate([
            'method' => ['required', Rule::enum(PaymentMethod::class)->only($methods->onlineMethods())],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64'],
        ], attributes: ['method' => 'phương thức thanh toán', 'idempotency_key' => 'mã yêu cầu']);

        return $this->resource($payments->payOnline($subscription, PaymentMethod::from($data['method']), $data['idempotency_key']));
    }

    public function bankTransfer(Request $request, Subscription $subscription, PaymentService $payments, PaymentFactory $methods): PaymentResource
    {
        Gate::authorize('purchase', $subscription);

        $data = $request->validate([
            'reference' => $methods->make(PaymentMethod::BankTransfer)->referenceRules(),
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64'],
        ], attributes: ['reference' => 'mã giao dịch ngân hàng', 'idempotency_key' => 'mã yêu cầu']);

        // Hội viên báo đã chuyển khoản; Admin đối soát rồi mới xác nhận.
        return $this->resource($payments->record($subscription, [...$data, 'method' => PaymentMethod::BankTransfer->value]));
    }

    private function resource(Payment $payment): PaymentResource
    {
        return new PaymentResource($payment->load(['subscription', 'latestLog']));
    }

    private function member(Request $request): Member
    {
        return $request->user()->member ?? abort(404);
    }
}
