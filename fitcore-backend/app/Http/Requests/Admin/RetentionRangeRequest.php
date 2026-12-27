<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;

/**
 * Khoảng ngày hết hạn của báo cáo giữ chân. Gói vừa hết hạn chưa đủ thời gian để gia hạn,
 * nên mặc định là 90 ngày kết thúc ở ngày gần nhất đã hết thời gian chờ.
 */
class RetentionRangeRequest extends ReportRangeRequest
{
    protected function defaultTo(): CarbonImmutable
    {
        $closed = CarbonImmutable::today()->subDays((int) config('gym.renewal_grace_days') + 1);

        // Chỉ nhập "từ ngày" gần đây hơn mốc mặc định thì xem đến hôm nay, không để khoảng bị ngược.
        return $this->filled('from') && $this->input('from') > $closed->toDateString() ? CarbonImmutable::today() : $closed;
    }

    protected function defaultDays(): int
    {
        return 90;
    }
}
