<?php

namespace App\Services\Payments;

use App\Models\Payment;

/** VNPay giả lập: không gọi ra ngoài, không có tiền thật, luôn thành công. */
class MockVnpayAdapter implements PaymentGateway
{
    public function charge(Payment $payment): GatewayResult
    {
        return new GatewayResult(true, 'VNPAY-'.$payment->code, 'Thanh toán qua cổng VNPay');
    }
}
