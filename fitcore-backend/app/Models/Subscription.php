<?php

namespace App\Models;

use App\Enums\PlanCategory;
use App\Enums\SubscriptionStatus;
use App\Enums\SubscriptionType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['member_id', 'membership_plan_id', 'plan_name', 'category', 'pt_sessions', 'gym_class_id', 'price', 'duration_days', 'type', 'start_date', 'end_date', 'created_by'])]
class Subscription extends Model
{
    use HasFactory;

    protected $attributes = ['category' => 'gym'];

    protected function casts(): array
    {
        return [
            'category' => PlanCategory::class,
            'pt_sessions' => 'integer',
            'price' => 'decimal:2',
            'duration_days' => 'integer',
            'type' => SubscriptionType::class,
            'status' => SubscriptionStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'expired_notified_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'membership_plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function gymClass(): BelongsTo
    {
        return $this->belongsTo(GymClass::class);
    }

    public function ptRecords(): HasMany
    {
        return $this->hasMany(PtSessionRecord::class);
    }

    /** Kèm số buổi PT đã dùng (không tính buổi đã hoàn lại) vào thuộc tính pt_used. */
    #[Scope]
    protected function withPtUsage(Builder $query): void
    {
        $query->withCount(['ptRecords as pt_used' => fn (Builder $query) => $query->whereNull('voided_at')]);
    }

    /** Gói có buổi PT và chưa dùng hết. */
    #[Scope]
    protected function withPtBalance(Builder $query): void
    {
        $query->whereNotNull('subscriptions.pt_sessions')->whereRaw(
            'subscriptions.pt_sessions > (select count(*) from pt_session_records r where r.subscription_id = subscriptions.id and r.voided_at is null)',
        );
    }

    /** Gói cho vào tập: đang hiệu lực; riêng gói chỉ có PT thì còn buổi. */
    #[Scope]
    protected function grantsEntry(Builder $query): void
    {
        $query->activeOn()->where(fn (Builder $query) => $query
            ->where('category', '!=', PlanCategory::Pt)
            ->orWhere(fn (Builder $query) => $query->withPtBalance()));
    }

    /**
     * Gói mà gói PT này được cộng nối hạn sau nó (hạn gói này = hạn gói đó + thời hạn), null nếu không cộng nối.
     * Hạn gói trước phải từ ngày bắt đầu trở đi; gói đã hết hạn trước đó không tính.
     */
    public function extendedFrom(): ?self
    {
        if ($this->category !== PlanCategory::Pt || ! $this->end_date) {
            return null;
        }

        $base = $this->end_date->copy()->subDays($this->duration_days);

        if ($base->lt($this->start_date)) {
            return null;
        }

        return self::query()
            ->where('member_id', $this->member_id)
            ->whereKeyNot($this->getKey())
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Suspended])
            ->whereNotNull('pt_sessions')
            ->whereDate('end_date', $base->toDateString())
            ->orderByDesc('id')
            ->first();
    }

    public function ptUsed(): int
    {
        return (int) ($this->pt_used ?? $this->ptRecords()->whereNull('voided_at')->count());
    }

    /**
     * Quy tắc duy nhất xác định gói đang hiệu lực: đã kích hoạt và ngày xét nằm trong thời hạn.
     */
    #[Scope]
    protected function activeOn(Builder $query, ?CarbonInterface $date = null): void
    {
        $day = ($date ?? today())->toDateString();

        $query->where('status', SubscriptionStatus::Active)
            ->whereDate('start_date', '<=', $day)
            ->whereDate('end_date', '>=', $day);
    }

    /** Hủy được mọi gói chưa hủy, trừ gói đã dùng hết thời hạn. */
    public function isCancellable(): bool
    {
        if ($this->status === SubscriptionStatus::Cancelled) {
            return false;
        }

        return $this->status !== SubscriptionStatus::Active || $this->end_date->toDateString() >= today()->toDateString();
    }

    public function isActiveOn(?CarbonInterface $date = null): bool
    {
        $day = ($date ?? today())->toDateString();

        return $this->status === SubscriptionStatus::Active
            && $this->start_date !== null
            && $this->end_date !== null
            && $this->start_date->toDateString() <= $day
            && $this->end_date->toDateString() >= $day;
    }
}
