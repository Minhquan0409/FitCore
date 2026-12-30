<?php

namespace App\Enums;

/** Một ngày công của huấn luyện viên do Admin chấm. */
enum TrainerAttendanceStatus: string
{
    case Present = 'present';
    case Late = 'late';
    case Absent = 'absent';
    case PaidLeave = 'paid_leave';
    case UnpaidLeave = 'unpaid_leave';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Đúng giờ',
            self::Late => 'Đi muộn',
            self::Absent => 'Vắng không phép',
            self::PaidLeave => 'Nghỉ phép, lễ (có lương)',
            self::UnpaidLeave => 'Nghỉ không lương',
        };
    }

    /** Ký hiệu trong ô của bảng chấm công. */
    public function symbol(): string
    {
        return match ($this) {
            self::Present => '✓',
            self::Late => 'M',
            self::Absent => 'V',
            self::PaidLeave => 'P',
            self::UnpaidLeave => 'KL',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::Present => 'success',
            self::Late => 'warning',
            self::Absent => 'danger',
            self::PaidLeave => 'info',
            self::UnpaidLeave => 'secondary',
        };
    }

    public function countsAsWorked(): bool
    {
        return in_array($this, [self::Present, self::Late, self::PaidLeave], true);
    }
}
