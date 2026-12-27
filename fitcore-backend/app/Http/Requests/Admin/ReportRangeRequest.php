<?php

namespace App\Http\Requests\Admin;

use App\Services\Reports\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Khoảng ngày và cách gom nhóm của các báo cáo; mặc định 30 ngày gần nhất. */
class ReportRangeRequest extends FormRequest
{
    public const MAX_DAYS = 366;

    /** Gom theo ngày chỉ cho khoảng ngắn để biểu đồ đọc được và truy vấn nhẹ. */
    public const MAX_DAILY_DAYS = 92;

    private const DEFAULT_DAYS = 30;

    public function authorize(): bool
    {
        return $this->user()->can('view-reports');
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group' => ['nullable', Rule::in([DateRange::GROUP_DAY, DateRange::GROUP_MONTH])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $range = $this->range();

            if ($range->days() > self::MAX_DAYS) {
                $validator->errors()->add('to', 'Khoảng thời gian tối đa '.self::MAX_DAYS.' ngày.');
            } elseif ($this->group() === DateRange::GROUP_DAY && $range->days() > self::MAX_DAILY_DAYS) {
                $validator->errors()->add('group', 'Chỉ gom theo ngày cho khoảng tối đa '.self::MAX_DAILY_DAYS.' ngày.');
            }
        }];
    }

    public function range(): DateRange
    {
        $to = $this->filled('to') ? CarbonImmutable::createFromFormat('Y-m-d', $this->input('to')) : $this->defaultTo();
        $from = $this->filled('from') ? CarbonImmutable::createFromFormat('Y-m-d', $this->input('from')) : $to->subDays($this->defaultDays() - 1);

        return new DateRange($from, $to);
    }

    protected function defaultTo(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }

    protected function defaultDays(): int
    {
        return self::DEFAULT_DAYS;
    }

    public function group(): string
    {
        return $this->input('group') ?: $this->range()->defaultGroup();
    }

    public function attributes(): array
    {
        return ['from' => 'ngày bắt đầu', 'to' => 'ngày kết thúc', 'group' => 'cách gom nhóm'];
    }
}
