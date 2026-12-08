<?php

namespace App\Services\Payments;

use App\Models\Payment;

/** Tiền mặt thu tại quầy: số phiếu thu là tùy chọn. */
class CashPayment implements PaymentStrategy
{
    public function isManual(): bool
    {
        return true;
    }

    public function referenceRules(): array
    {
        return ['nullable', 'string', 'max:100'];
    }

    public function problem(Payment $payment): ?string
    {
        return null;
    }
}
