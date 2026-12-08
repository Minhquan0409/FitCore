<?php

namespace App\Services\Payments;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;

/** Chuyển khoản: bắt buộc có mã giao dịch ngân hàng để đối soát, và mã không được dùng lại. */
class BankTransferPayment implements PaymentStrategy
{
    public function isManual(): bool
    {
        return true;
    }

    public function referenceRules(): array
    {
        return ['required', 'string', 'max:100'];
    }

    public function problem(Payment $payment): ?string
    {
        if (blank($payment->reference)) {
            return 'Giao dịch chuyển khoản phải có mã giao dịch ngân hàng.';
        }

        $used = Payment::query()
            ->where('method', PaymentMethod::BankTransfer)
            ->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Refunded])
            ->where('reference', $payment->reference)
            ->when($payment->exists, fn ($query) => $query->whereKeyNot($payment->getKey()))
            ->exists();

        return $used ? 'Mã giao dịch ngân hàng này đã được xác nhận cho giao dịch khác.' : null;
    }
}
