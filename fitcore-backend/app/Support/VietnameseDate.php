<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Định dạng ngày theo cách người Việt đọc. */
class VietnameseDate
{
    private const WEEKDAYS = [
        1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', 7 => 'Chủ nhật',
    ];

    /** "Thứ Sáu", "Chủ nhật"… theo múi giờ của $date. */
    public static function weekday(CarbonInterface $date): string
    {
        return self::WEEKDAYS[$date->dayOfWeekIso];
    }
}
