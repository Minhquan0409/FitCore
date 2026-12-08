<?php

namespace App\Services\Payments;

use App\Models\Payment;

/** Hội viên tự trả qua cổng, kết quả do cổng quyết định nên Admin không ghi nhận hay xác nhận bằng tay. */
class OnlinePayment implements PaymentStrategy
{
    public function isManual(): bool
    {
        return false;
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
