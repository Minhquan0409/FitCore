<?php

namespace App\Enums;

/** scheduled → completed | absent | cancelled; ba trạng thái sau là kết thúc. */
enum PtAppointmentStatus: string
{
    case Scheduled = 'scheduled';
    case Completed = 'completed';
    case Absent = 'absent';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Đã lên lịch',
            self::Completed => 'Hoàn thành',
            self::Absent => 'Vắng mặt',
            self::Cancelled => 'Đã hủy',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::Scheduled => 'primary',
            self::Completed => 'success',
            self::Absent => 'danger',
            self::Cancelled => 'secondary',
        };
    }
}
