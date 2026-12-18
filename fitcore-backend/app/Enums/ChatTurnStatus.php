<?php

namespace App\Enums;

enum ChatTurnStatus: string
{
    case Answered = 'answered';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Answered => 'Đã trả lời',
            self::Failed => 'Lỗi',
        };
    }

    /** Tên màu Bootstrap dùng cho nhãn trạng thái. */
    public function color(): string
    {
        return match ($this) {
            self::Answered => 'success',
            self::Failed => 'danger',
        };
    }
}
