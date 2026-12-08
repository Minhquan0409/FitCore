<?php

namespace App\Services\Payments;

/** Kết quả từ cổng thanh toán, không phụ thuộc định dạng của nhà cung cấp. */
final readonly class GatewayResult
{
    public function __construct(
        public bool $success,
        public string $reference,
        public string $info,
    ) {}
}
