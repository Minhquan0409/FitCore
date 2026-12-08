<?php

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\SubscriptionAction;
use App\Enums\SubscriptionStatus;
use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn payments (kèm confirmer, subscription, latestLog.user) và events.performer.
 *
 * @mixin Subscription
 */
class SubscriptionResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        $isAdmin = $request->user()->hasRole(Role::Admin);
        $cancellation = $this->events->firstWhere('action', SubscriptionAction::Cancelled);
        $suspension = $this->status === SubscriptionStatus::Suspended
            ? $this->events->where('action', SubscriptionAction::Suspended)->sortByDesc('id')->first()
            : null;

        return [
            'id' => $this->id,
            'plan_name' => $this->plan_name,
            'category' => $this->option($this->category),
            'class_name' => $this->gymClass?->name,
            'pt' => $this->pt_sessions === null ? null : [
                'total' => $this->pt_sessions,
                'used' => $this->ptUsed(),
                'remaining' => $this->pt_sessions - $this->ptUsed(),
            ],
            'price' => $this->price,
            'duration_days' => $this->duration_days,
            'type' => $this->option($this->type),
            'state' => $this->state(),
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'created_at' => $this->created_at->toIso8601String(),
            'payments' => PaymentResource::collection($this->payments),
            'suspension' => $suspension ? [
                'since' => $suspension->from_date->toDateString(),
                'reason' => $this->when($isAdmin, fn () => $suspension->reason),
            ] : null,
            'cancellation' => $cancellation ? [
                'at' => $cancellation->created_at->toIso8601String(),
                'reason' => $this->when($isAdmin, fn () => $cancellation->reason),
                'by' => $this->when($isAdmin, fn () => $cancellation->performer->name),
            ] : null,
            // Nội dung chuyển khoản để Admin đối soát.
            'transfer_content' => $this->when(! $isAdmin && $this->status === SubscriptionStatus::Pending,
                fn () => "FITCORE {$this->member->member_code} DK{$this->id}"),
            'can_pay' => $this->when($isAdmin, fn () => $this->status === SubscriptionStatus::Pending
                && ! $this->payments->contains('status', PaymentStatus::Pending)),
            'can_cancel' => $this->when($isAdmin, fn () => $this->isCancellable()),
            'can_suspend' => $this->when($isAdmin, fn () => $this->isActiveOn()),
        ];
    }

    /** Trạng thái hiển thị: "chưa bắt đầu" và "hết hạn" được suy ra từ ngày, không lưu. */
    private function state(): array
    {
        if ($this->status !== SubscriptionStatus::Active) {
            return $this->option($this->status);
        }

        if ($this->isActiveOn()) {
            return ['value' => 'current', 'label' => 'Đang hiệu lực', 'color' => 'success'];
        }

        return $this->start_date->isFuture()
            ? ['value' => 'upcoming', 'label' => 'Chưa bắt đầu', 'color' => 'info']
            : ['value' => 'expired', 'label' => 'Hết hạn', 'color' => 'dark'];
    }
}
