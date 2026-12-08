<?php

namespace App\Enums;

enum SubscriptionType: string
{
    case NewSubscription = 'new';
    case Renewal = 'renewal';

    public function label(): string
    {
        return match ($this) {
            self::NewSubscription => 'Đăng ký mới',
            self::Renewal => 'Gia hạn',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::NewSubscription => 'info',
            self::Renewal => 'info',
        };
    }
}
