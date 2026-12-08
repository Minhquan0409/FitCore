<?php

namespace App\Enums;

enum SubscriptionAction: string
{
    case Suspended = 'suspended';
    case Resumed = 'resumed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Suspended => 'Tạm ngưng',
            self::Resumed => 'Mở lại',
            self::Cancelled => 'Hủy',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::Suspended => 'info',
            self::Resumed => 'success',
            self::Cancelled => 'secondary',
        };
    }
}
