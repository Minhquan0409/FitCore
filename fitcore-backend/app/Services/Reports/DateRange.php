<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

/** Khoảng ngày của một báo cáo, tính theo múi giờ ứng dụng; cả hai đầu đều được tính. */
final class DateRange
{
    public const GROUP_DAY = 'day';

    public const GROUP_MONTH = 'month';

    /** Dưới ngưỡng này gom theo ngày, từ ngưỡng trở lên gom theo tháng. */
    public const DAILY_LIMIT_DAYS = 62;

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public function __construct(CarbonImmutable $from, CarbonImmutable $to)
    {
        $this->from = $from->startOfDay();
        $this->to = $to->endOfDay();
    }

    public static function parse(string $from, string $to): self
    {
        return new self(CarbonImmutable::createFromFormat('Y-m-d', $from), CarbonImmutable::createFromFormat('Y-m-d', $to));
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to->startOfDay()) + 1;
    }

    public function defaultGroup(): string
    {
        return $this->days() <= self::DAILY_LIMIT_DAYS ? self::GROUP_DAY : self::GROUP_MONTH;
    }

    /** Biểu thức SQL cắt một cột ngày giờ thành khóa nhóm. */
    public static function sqlBucket(string $column, string $group): string
    {
        return $group === self::GROUP_DAY ? "DATE_FORMAT({$column}, '%Y-%m-%d')" : "DATE_FORMAT({$column}, '%Y-%m')";
    }

    /**
     * Mọi khóa nhóm trong khoảng, kể cả nhóm không có dữ liệu, để biểu đồ không bị đứt quãng.
     *
     * @return list<string>
     */
    public function buckets(string $group): array
    {
        $keys = [];
        $cursor = $group === self::GROUP_DAY ? $this->from : $this->from->startOfMonth();
        $step = $group === self::GROUP_DAY ? 'addDay' : 'addMonth';
        $format = $group === self::GROUP_DAY ? 'Y-m-d' : 'Y-m';

        while ($cursor->lte($this->to)) {
            $keys[] = $cursor->format($format);
            $cursor = $cursor->{$step}();
        }

        return $keys;
    }

    /** Điền số 0 cho nhóm không có dữ liệu. */
    public function fill(string $group, iterable $values, string $key = 'value'): array
    {
        $values = collect($values);

        return array_map(fn (string $bucket) => ['bucket' => $bucket, $key => $values[$bucket] ?? 0], $this->buckets($group));
    }
}
