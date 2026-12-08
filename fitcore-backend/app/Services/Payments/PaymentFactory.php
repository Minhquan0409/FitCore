<?php

namespace App\Services\Payments;

use App\Enums\PaymentMethod;
use InvalidArgumentException;

class PaymentFactory
{
    public function make(PaymentMethod $method): PaymentStrategy
    {
        return match ($method) {
            PaymentMethod::Cash => new CashPayment,
            PaymentMethod::BankTransfer => new BankTransferPayment,
            PaymentMethod::Vnpay, PaymentMethod::Momo, PaymentMethod::Simulated => new OnlinePayment,
        };
    }

    public function gateway(PaymentMethod $method): PaymentGateway
    {
        return match ($method) {
            PaymentMethod::Vnpay => new MockVnpayAdapter,
            PaymentMethod::Momo => new MockMomoAdapter,
            default => throw new InvalidArgumentException("Phương thức {$method->value} không có cổng thanh toán."),
        };
    }

    /** @return list<PaymentMethod> các cổng hội viên chọn được trên web */
    public function onlineMethods(): array
    {
        return [PaymentMethod::Vnpay, PaymentMethod::Momo];
    }

    /** @return list<PaymentMethod> các phương thức Admin dùng được tại quầy */
    public function manualMethods(): array
    {
        return array_values(array_filter(PaymentMethod::cases(), fn (PaymentMethod $method) => $this->make($method)->isManual()));
    }
}
