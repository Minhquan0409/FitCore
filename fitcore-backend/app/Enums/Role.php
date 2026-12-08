<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Trainer = 'trainer';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Quản trị viên',
            self::Trainer => 'Huấn luyện viên',
            self::Member => 'Hội viên',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::Admin => 'dark',
            self::Trainer => 'info',
            self::Member => 'secondary',
        };
    }
}
