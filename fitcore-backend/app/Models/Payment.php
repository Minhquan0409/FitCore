<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

#[Fillable(['code', 'idempotency_key', 'subscription_id', 'member_id', 'amount', 'method', 'reference', 'note'])]
class Payment extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'paid_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** Nhật ký xác nhận, đóng và hoàn tiền: ai làm, lúc nào, vì sao. */
    public function logs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject');
    }

    public function latestLog(): MorphOne
    {
        return $this->morphOne(ActivityLog::class, 'subject')->latestOfMany();
    }

    /** Chỉ giao dịch đã thu tiền mới có phiếu thu, kể cả khi sau đó đã hoàn. */
    public function hasReceipt(): bool
    {
        return in_array($this->status, [PaymentStatus::Paid, PaymentStatus::Refunded], true);
    }

    /** Chỉ hoàn toàn phần giao dịch đã thu; gói đã dùng hết thời hạn thì chỉ hoàn khoản thu thừa. */
    public function isRefundableFor(Subscription $subscription): bool
    {
        return $this->status === PaymentStatus::Paid
            && ($subscription->status === SubscriptionStatus::Cancelled || $subscription->isCancellable());
    }
}
