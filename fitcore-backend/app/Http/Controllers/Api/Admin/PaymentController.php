<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\Subscription;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    private const PER_PAGE = 10;

    private const RELATIONS = ['subscription', 'member.user', 'confirmer', 'latestLog.user'];

    public function __construct(private PaymentService $payments) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Payment::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
        ]);

        $payments = Payment::query()
            ->with(self::RELATIONS)
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn ($query) => $query
                    ->whereLike('code', $like)
                    ->orWhereLike('reference', $like)
                    ->orWhereHas('member', fn ($query) => $query->whereLike('member_code', $like)
                        ->orWhereHas('user', fn ($query) => $query->search($search))));
            })
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['method'] ?? null, fn ($query, $method) => $query->where('method', $method))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return PaymentResource::collection($payments);
    }

    /** Trả 201 khi tạo mới, 200 khi yêu cầu được gửi lại. */
    public function store(StorePaymentRequest $request, Subscription $subscription): PaymentResource
    {
        $payment = $this->payments->record($subscription, $request->validated());

        return new PaymentResource($payment->load(self::RELATIONS));
    }

    public function confirm(Request $request, Payment $payment): PaymentResource
    {
        Gate::authorize('process', $payment);

        return new PaymentResource($this->payments->confirm($payment, $request->user())->load(self::RELATIONS));
    }

    public function close(Request $request, Payment $payment): PaymentResource
    {
        Gate::authorize('process', $payment);

        $data = $request->validate([
            'status' => ['required', Rule::enum(PaymentStatus::class)->only([PaymentStatus::Failed, PaymentStatus::Cancelled])],
            'note' => ['nullable', 'string', 'max:255'],
        ], attributes: ['status' => 'kết quả', 'note' => 'ghi chú']);

        $payment = $this->payments->close($payment, PaymentStatus::from($data['status']), $data['note'] ?? null, $request->user());

        return new PaymentResource($payment->load(self::RELATIONS));
    }

    public function refund(Request $request, Payment $payment): PaymentResource
    {
        Gate::authorize('process', $payment);

        // Lý do được ghép vào lịch sử gói (cột 255 ký tự) cùng mã giao dịch.
        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:200']],
            attributes: ['reason' => 'lý do hoàn tiền'],
        );

        return new PaymentResource($this->payments->refund($payment, $data['reason'], $request->user())->load(self::RELATIONS));
    }
}
