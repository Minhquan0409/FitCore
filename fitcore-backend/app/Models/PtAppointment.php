<?php

namespace App\Models;

use App\Enums\PtAppointmentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Trạng thái chỉ đổi qua PtAppointmentService và PtAppointmentCoverage. */
#[Fillable(['member_id', 'trainer_id', 'starts_at', 'ends_at', 'note', 'created_by'])]
class PtAppointment extends Model
{
    protected $attributes = ['status' => 'scheduled'];

    protected function casts(): array
    {
        return [
            'status' => PtAppointmentStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class);
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(PtSessionRecord::class, 'pt_session_record_id');
    }

    #[Scope]
    protected function scheduled(Builder $query): void
    {
        $query->where('status', PtAppointmentStatus::Scheduled);
    }

    /** Giao nhau với khoảng [$from, $to); hai lịch nối đuôi nhau không tính là trùng. */
    #[Scope]
    protected function overlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }

    public function isScheduled(): bool
    {
        return $this->status === PtAppointmentStatus::Scheduled;
    }

    /** Chỉ xác nhận hoàn thành hoặc vắng mặt khi buổi tập đã bắt đầu. */
    public function hasStarted(): bool
    {
        return ! $this->starts_at->isFuture();
    }
}
