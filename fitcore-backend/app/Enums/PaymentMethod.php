<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Vnpay = 'vnpay';
    case Momo = 'momo';
    /** Chỉ còn ở giao dịch cũ; giao dịch mới dùng cổng giả lập VNPay hoặc MoMo. */
    case Simulated = 'simulated';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Tiền mặt',
            self::BankTransfer => 'Chuyển khoản',
            self::Vnpay => 'VNPay',
            self::Momo => 'MoMo',
            self::Simulated => 'Trực tuyến khác',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::Cash => 'secondary',
            self::BankTransfer => 'info',
            self::Vnpay => 'primary',
            self::Momo => 'danger',
            self::Simulated => 'dark',
        };
    }
}
