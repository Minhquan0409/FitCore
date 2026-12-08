<?php

namespace App\Services\Payments;

use App\Models\Payment;

/** MoMo giả lập: không gọi ra ngoài, không có tiền thật, luôn thành công. */
class MockMomoAdapter implements PaymentGateway
{
    public function charge(Payment $payment): GatewayResult
    {
        return new GatewayResult(true, 'MOMO-'.$payment->code, 'Thanh toán qua ví MoMo');
    }
}
