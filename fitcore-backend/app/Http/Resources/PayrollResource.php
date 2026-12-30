<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\Payroll;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn approver. Tổng tiền chỉ có khi truy vấn kèm withSum('items', 'total') và đã duyệt.
 *
 * @mixin Payroll
 */
class PayrollResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'month' => $this->month,
            'label' => $this->label(),
            'standard_days' => $this->standard_days,
            'status' => $this->option($this->status),
            'ended' => $this->endsAt()->isPast(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'approved_by' => $this->approver?->name,
            'total' => $this->isDraft() || $this->items_sum_total === null ? null : (int) $this->items_sum_total,
        ];
    }
}
