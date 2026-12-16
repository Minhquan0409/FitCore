<?php

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\Payment;
use App\Services\Payments\PaymentFactory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn subscription và latestLog. Ghi chú nội bộ, người thực hiện và lý do chỉ trả cho Admin.
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        $isAdmin = $request->user()->hasRole(Role::Admin);
        $closed = in_array($this->status, [PaymentStatus::Failed, PaymentStatus::Cancelled, PaymentStatus::Refunded], true);
        $log = $closed ? $this->latestLog : null;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'amount' => $this->amount,
            'method' => $this->option($this->method),
            'status' => $this->option($this->status),
            'reference' => $this->reference,
            'created_at' => $this->created_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'plan_name' => $this->whenLoaded('subscription', fn () => $this->subscription->plan_name),
            'member' => $this->whenLoaded('member', fn () => [
                'id' => $this->member->id,
                'name' => $this->member->user->name,
                'member_code' => $this->member->member_code,
            ]),
            'note' => $this->when($isAdmin, fn () => $this->note),
            'confirmed_by' => $this->when($isAdmin && $this->relationLoaded('confirmer'), fn () => $this->confirmer?->name),
            // Lần đóng hoặc hoàn tiền.
            'closure' => $log ? [
                'at' => $log->created_at->toIso8601String(),
                'by' => $this->when($isAdmin, fn () => $log->user?->name),
                'reason' => $this->when($isAdmin, fn () => $log->changes['reason'] ?? null),
            ] : null,
            'has_receipt' => $this->hasReceipt(),
            'can_refund' => $this->when($isAdmin, fn () => $this->isRefundableFor($this->subscription)),
            'can_confirm' => $this->when($isAdmin, fn () => $this->status === PaymentStatus::Pending
                && app(PaymentFactory::class)->make($this->method)->isManual()),
        ];
    }
}
