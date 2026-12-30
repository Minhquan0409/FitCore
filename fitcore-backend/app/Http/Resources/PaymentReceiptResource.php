<?php

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Support\VietnameseMoney;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dữ liệu in trên phiếu thu; không kèm ghi chú hay người xử lý nội bộ.
 * Cần nạp sẵn subscription, member.user và latestLog.
 *
 * @mixin Payment
 */
class PaymentReceiptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $subscription = $this->subscription;
        // Gói đã hủy thì không còn hiệu lực để in; tạm ngưng, mở lại có thể làm đổi ngày kết thúc.
        $hasPeriod = $subscription->status !== SubscriptionStatus::Cancelled && $subscription->start_date;
        $base = $hasPeriod ? $subscription->extendedFrom() : null;

        return [
            'gym' => [
                'name' => config('gym.name'),
                'address' => config('gym.address'),
                'phone' => config('gym.phone'),
            ],
            'code' => $this->code,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'refunded_at' => $this->status === PaymentStatus::Refunded ? $this->latestLog?->created_at->toIso8601String() : null,
            'member' => [
                'name' => $this->member->user->name,
                'member_code' => $this->member->member_code,
                'phone' => $this->member->user->phone,
            ],
            'plan_name' => $subscription->plan_name,
            'duration_days' => $subscription->duration_days,
            'pt_sessions' => $subscription->pt_sessions,
            'start_date' => $hasPeriod ? $subscription->start_date->toDateString() : null,
            'end_date' => $hasPeriod ? $subscription->end_date->toDateString() : null,
            // Giải thích vì sao hiệu lực của gói PT dài hơn thời lượng đã mua.
            'extended_from' => $base ? ['plan_name' => $base->plan_name, 'end_date' => $base->end_date->toDateString()] : null,
            'method' => $this->method->label(),
            'reference' => $this->reference,
            'amount' => $this->amount,
            'amount_in_words' => VietnameseMoney::inWords($this->amount),
        ];
    }
}
