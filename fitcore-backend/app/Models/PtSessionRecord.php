<?php

namespace App\Models;

use App\Enums\PtAppointmentStatus;
use App\Services\PayrollSettings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['subscription_id', 'member_id', 'trainer_id', 'performed_at', 'note', 'idempotency_key', 'recorded_by'])]
class PtSessionRecord extends Model
{
    protected function casts(): array
    {
        return [
            'performed_at' => 'datetime',
            'voided_at' => 'datetime',
            'commission_amount' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Hoa hồng chốt theo đơn giá tại lúc trừ buổi.
        static::creating(function (PtSessionRecord $record) {
            $record->commission_amount ??= app(PayrollSettings::class)->ptRate();
        });
    }

    /** Lịch hẹn đã sinh ra buổi này, nếu có. */
    public function appointment(): HasOne
    {
        return $this->hasOne(PtAppointment::class, 'pt_session_record_id');
    }

    /** Buổi bị trừ do hội viên vắng hoặc báo nghỉ trễ, không phải buổi đã tập. */
    public function isMissed(): bool
    {
        return $this->appointment?->status === PtAppointmentStatus::Absent;
    }

    /** Chỉ các buổi đã dạy thật. */
    #[Scope]
    protected function attended(Builder $query): void
    {
        $query->whereDoesntHave('appointment', fn (Builder $query) => $query->where('status', PtAppointmentStatus::Absent));
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
