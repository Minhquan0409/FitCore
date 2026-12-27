<?php

namespace App\Enums;

/** Lý do một hội viên được xếp vào nhóm có nguy cơ nghỉ tập. */
enum RetentionRisk: string
{
    case Inactive = 'inactive';
    case Expiring = 'expiring';
    case Lapsed = 'lapsed';

    public function label(): string
    {
        return match ($this) {
            self::Inactive => 'Lâu không đến',
            self::Expiring => 'Sắp hết hạn',
            self::Lapsed => 'Vừa hết hạn',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::Inactive => 'warning',
            self::Expiring => 'info',
            self::Lapsed => 'danger',
        };
    }
}
