<?php

namespace App\Enums;

/** Suy ra từ giờ vào, giờ ra; không lưu trong database. */
enum AttendanceState: string
{
    case Inside = 'inside';
    case Completed = 'completed';
    case Forgotten = 'forgotten';

    public function label(): string
    {
        return match ($this) {
            self::Inside => 'Đang tập',
            self::Completed => 'Đã về',
            self::Forgotten => 'Quên check-out',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::Inside => 'success',
            self::Completed => 'secondary',
            self::Forgotten => 'warning',
        };
    }
}
