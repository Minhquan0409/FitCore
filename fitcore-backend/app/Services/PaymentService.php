<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Events\PaymentCompleted;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\PaymentFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Giao dịch: pending → paid | failed | cancelled; paid → refunded. Một lần trả đủ giá thì gói được kích hoạt.
 */
class PaymentService
{
    public function __construct(private SubscriptionService $subscriptions, private PaymentFactory $methods) {}

    /**
     * Số tiền luôn lấy từ gói đăng ký. Gửi lại cùng khóa idempotency trả về giao dịch đã tạo.
     *
     * @param  array{method: string, idempotency_key: string, reference?: ?string, note?: ?string}  $data
     *
     * @throws ValidationException
     */
    public function record(Subscription $subscription, array $data): Payment
    {
        $member = $subscription->member;

        return DB::transaction(function () use ($subscription, $member, $data) {
            $this->subscriptions->lockAccount($member);
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            $existing = Payment::query()->where('idempotency_key', $data['idempotency_key'])->first();

            if ($existing) {
                if ($existing->subscription_id !== $subscription->id || $existing->method->value !== $data['method']) {
                    $this->reject('method', 'Yêu cầu này đã được dùng cho giao dịch khác, hãy mở lại biểu mẫu.');
                }

                return $existing;
            }

            if ($subscription->status !== SubscriptionStatus::Pending) {
                $this->reject('method', 'Chỉ ghi nhận thanh toán cho đăng ký đang chờ thanh toán.');
            }

            if ($subscription->payments()->where('status', PaymentStatus::Pending)->exists()) {
                $this->reject('method', 'Đăng ký này đã có giao dịch chờ xác nhận.');
            }

            $payment = new Payment([
                'code' => 'TMP'.Str::random(16),
                'idempotency_key' => $data['idempotency_key'],
                'subscription_id' => $subscription->id,
                'member_id' => $subscription->member_id,
                'amount' => $subscription->price,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
            ]);
            $payment->forceFill(['status' => PaymentStatus::Pending]);

            if ($problem = $this->methods->make($payment->method)->problem($payment)) {
                $this->reject('reference', $problem);
            }

            $payment->save();
            // Mã sinh từ khóa chính nên không trùng khi tạo đồng thời.
            $payment->update(['code' => sprintf('GD%06d', $payment->id)]);

            return $payment;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Hội viên trả đơn chờ qua một cổng: ghi giao dịch, gọi cổng và kích hoạt gói trong cùng transaction.
     * Gửi lại cùng khóa idempotency trả về giao dịch đã tạo. Cổng giả lập trả kết quả ngay trong tiến trình;
     * cổng thật phải được gọi ngoài transaction và xác nhận qua callback.
     *
     * @throws ValidationException
     */
    public function payOnline(Subscription $subscription, PaymentMethod $method, string $idempotencyKey): Payment
    {
        if (! config('payments.simulation')) {
            $this->reject('method', 'Thanh toán trực tuyến đang tắt.');
        }

        $gateway = $this->methods->gateway($method);
        $member = $subscription->member;

        return DB::transaction(function () use ($subscription, $member, $method, $gateway, $idempotencyKey) {
            $account = $this->subscriptions->lockAccount($member);
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            $existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                if ($existing->subscription_id !== $subscription->id || $existing->method !== $method) {
                    $this->reject('method', 'Yêu cầu này đã được dùng cho giao dịch khác, hãy mở lại biểu mẫu.');
                }

                return $existing;
            }

            if (! $account->isActive()) {
                $this->reject('method', 'Tài khoản đã ngừng hoạt động.');
            }

            if ($subscription->status !== SubscriptionStatus::Pending) {
                $this->reject('method', 'Đơn này không còn chờ thanh toán.');
            }

            if ($this->subscriptions->hasSuspension($subscription->member_id)) {
                $this->reject('method', 'Bạn đang tạm ngưng gói tập, hãy liên hệ quầy để mở lại.');
            }

            if ($subscription->payments()->where('status', PaymentStatus::Pending)->exists()) {
                $this->reject('method', 'Đơn này đang có giao dịch chờ xác nhận.');
            }

            $payment = new Payment([
                'code' => 'TMP'.Str::random(16),
                'idempotency_key' => $idempotencyKey,
                'subscription_id' => $subscription->id,
                'member_id' => $subscription->member_id,
                'amount' => $subscription->price,
                'method' => $method,
            ]);
            $payment->forceFill(['status' => PaymentStatus::Pending])->save();
            $payment->update(['code' => sprintf('GD%06d', $payment->id)]);

            $result = $gateway->charge($payment);

            $payment->forceFill([
                'status' => $result->success ? PaymentStatus::Paid : PaymentStatus::Failed,
                'paid_at' => $result->success ? now() : null,
                'reference' => $result->reference,
                'note' => $result->info,
            ])->save();
            $this->log($payment, $result->success ? 'payment.confirmed' : 'payment.failed', null, $result->success ? null : $result->info);

            if ($result->success) {
                $this->subscriptions->activate($subscription);
                PaymentCompleted::dispatch($payment);
            }

            return $payment;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Xác nhận đã nhận tiền và kích hoạt gói trong cùng một transaction.
     *
     * @throws ValidationException
     */
    public function confirm(Payment $payment, User $actor): Payment
    {
        $member = $payment->member;

        try {
            return DB::transaction(function () use ($payment, $member, $actor) {
                $account = $this->subscriptions->lockAccount($member);
                $subscription = Subscription::query()->lockForUpdate()->findOrFail($payment->subscription_id);
                $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

                $this->ensurePending($payment, 'payment');

                if (! $this->methods->make($payment->method)->isManual()) {
                    $this->reject('payment', 'Giao dịch trực tuyến chỉ được xác nhận bằng kết quả từ cổng thanh toán.');
                }

                if (! $account->isActive()) {
                    $this->reject('payment', 'Hội viên đã ngừng hoạt động, hãy mở khóa trước khi xác nhận.');
                }

                if ($subscription->status !== SubscriptionStatus::Pending) {
                    $this->reject('payment', 'Đăng ký không còn ở trạng thái chờ thanh toán.');
                }

                if ($this->subscriptions->hasSuspension($subscription->member_id)) {
                    $this->reject('payment', 'Hội viên đang tạm ngưng gói, hãy mở lại trước khi xác nhận.');
                }

                if ($payment->amount !== $subscription->price) {
                    $this->reject('payment', 'Số tiền giao dịch không khớp giá gói đăng ký.');
                }

                if ($problem = $this->methods->make($payment->method)->problem($payment)) {
                    $this->reject('payment', $problem);
                }

                $payment->forceFill([
                    'status' => PaymentStatus::Paid,
                    'paid_at' => now(),
                    'confirmed_by' => $actor->id,
                ])->save();
                $this->log($payment, 'payment.confirmed', $actor);

                $this->subscriptions->activate($subscription);
                PaymentCompleted::dispatch($payment);

                return $payment;
            }, SubscriptionService::ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            $this->reject('payment', 'Mã giao dịch ngân hàng này đã được xác nhận cho giao dịch khác.');
        }
    }

    /**
     * Đóng giao dịch chờ khi không nhận được tiền; đăng ký vẫn chờ thanh toán để ghi nhận lại.
     *
     * @throws ValidationException
     */
    public function close(Payment $payment, PaymentStatus $status, ?string $note, User $actor): Payment
    {
        $member = $payment->member;

        return DB::transaction(function () use ($payment, $member, $status, $note, $actor) {
            $this->subscriptions->lockAccount($member);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            $this->ensurePending($payment, 'status');

            $payment->forceFill(['status' => $status, 'note' => $note ?? $payment->note])->save();
            $this->log($payment, 'payment.'.$status->value, $actor, $note);

            return $payment;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Ghi nhận đã trả lại toàn bộ tiền (việc chi tiền làm ngoài hệ thống) và hủy gói tương ứng.
     *
     * @throws ValidationException
     */
    public function refund(Payment $payment, string $reason, User $actor): Payment
    {
        $member = $payment->member;

        return DB::transaction(function () use ($payment, $member, $reason, $actor) {
            $this->subscriptions->lockAccount($member);
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($payment->subscription_id);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if (! $payment->isRefundableFor($subscription)) {
                $this->reject('reason', 'Chỉ hoàn tiền được giao dịch đã thu của gói chưa hết hạn.');
            }

            $payment->forceFill(['status' => PaymentStatus::Refunded])->save();
            $this->log($payment, 'payment.refunded', $actor, $reason);

            // Gói còn một giao dịch đã thu khác (trả hai lần) thì chỉ hoàn tiền, không hủy gói.
            if ($subscription->status !== SubscriptionStatus::Cancelled
                && ! $subscription->payments()->where('status', PaymentStatus::Paid)->exists()) {
                $this->subscriptions->cancelLocked($subscription, "Hoàn tiền {$payment->code}: {$reason}", $actor);
            }

            return $payment;
        }, SubscriptionService::ATTEMPTS);
    }

    /** actor là null khi kết quả đến từ cổng thanh toán. */
    private function log(Payment $payment, string $action, ?User $actor, ?string $reason = null): void
    {
        $payment->logs()->create(['user_id' => $actor?->id, 'action' => $action, 'changes' => ['reason' => $reason]]);
    }

    private function ensurePending(Payment $payment, string $field): void
    {
        if ($payment->status !== PaymentStatus::Pending) {
            $this->reject($field, 'Giao dịch đã được xử lý ('.mb_strtolower($payment->status->label()).').');
        }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
