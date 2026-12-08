<?php

namespace App\Services\Payments;

use App\Models\Payment;

interface PaymentStrategy
{
    /** Admin tự ghi nhận và xác nhận được; false nghĩa là chỉ cổng thanh toán quyết định kết quả. */
    public function isManual(): bool;

    /** Quy tắc kiểm tra mã tham chiếu khi ghi nhận giao dịch. */
    public function referenceRules(): array;

    /** Lý do giao dịch chưa được phép ghi nhận hoặc xác nhận; null nếu hợp lệ. */
    public function problem(Payment $payment): ?string;
}
