<?php

namespace App\Services\Payments;

use App\Models\Payment;

/** Cổng thanh toán trực tuyến. Mỗi nhà cung cấp có một Adapter; hiện đều là bản giả lập. */
interface PaymentGateway
{
    public function charge(Payment $payment): GatewayResult;
}
