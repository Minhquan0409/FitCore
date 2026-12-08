<?php

namespace App\Enums;

enum PlanCategory: string
{
    case Gym = 'gym';
    case Pt = 'pt';
    case Combo = 'combo';
    /** Bộ môn bán riêng theo tháng: Yoga, Zumba, Kickboxing… */
    case GymClass = 'class';

    public function label(): string
    {
        return match ($this) {
            self::Gym => 'Gym',
            self::Pt => 'PT',
            self::Combo => 'Combo',
            self::GymClass => 'Lớp bộ môn',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::Gym => 'dark',
            self::Pt => 'primary',
            self::Combo => 'success',
            self::GymClass => 'info',
        };
    }

    public function hasPtSessions(): bool
    {
        return $this === self::Pt || $this === self::Combo;
    }
}
