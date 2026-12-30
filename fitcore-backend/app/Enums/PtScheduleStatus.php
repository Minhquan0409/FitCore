<?php

namespace App\Enums;

/** pending → approved | rejected | withdrawn; approved → replaced | ended. */
enum PtScheduleStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Replaced = 'replaced';
    case Ended = 'ended';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ duyệt',
            self::Approved => 'Đang áp dụng',
            self::Rejected => 'Bị từ chối',
            self::Withdrawn => 'Đã rút',
            self::Replaced => 'Đã thay thế',
            self::Ended => 'Đã kết thúc',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Withdrawn, self::Replaced, self::Ended => 'secondary',
        };
    }
}
