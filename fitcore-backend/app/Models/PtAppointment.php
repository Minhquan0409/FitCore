<?php

namespace App\Models;

use App\Enums\PtAppointmentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Trạng thái chỉ đổi qua PtAppointmentService và PtAppointmentCoverage. */
#[Fillable(['member_id', 'trainer_id', 'starts_at', 'ends_at', 'note', 'created_by', 'makeup_of_id', 'pt_schedule_id'])]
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
            'member_reported_at' => 'datetime',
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

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(PtSchedule::class, 'pt_schedule_id');
    }

    /** Huấn luyện viên chính khi buổi này có người dạy thay. */
    public function originalTrainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class, 'original_trainer_id');
    }

    public function isSubstituted(): bool
    {
        return $this->original_trainer_id !== null;
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(PtSessionRecord::class, 'pt_session_record_id');
    }

    /** Các lịch đã xếp để dạy bù cho lịch này. */
    public function makeups(): HasMany
    {
        return $this->hasMany(self::class, 'makeup_of_id');
    }

    /**
     * Hội viên báo nghỉ sớm mà chưa có lịch bù. Lịch bù bị phòng gym hủy thì cần xếp lại;
     * lịch bù mà hội viên lại báo nghỉ thì chính lịch bù đó mới là lịch cần bù.
     */
    #[Scope]
    protected function needsMakeup(Builder $query): void
    {
        $query->where('status', PtAppointmentStatus::Cancelled)
            ->whereNotNull('member_reported_at')
            ->whereDoesntHave('makeups', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('status', '!=', PtAppointmentStatus::Cancelled)
                ->orWhereNotNull('member_reported_at')));
    }

    /** Bản trên bộ nhớ của scopeNeedsMakeup; cần nạp sẵn makeups. */
    public function awaitsMakeup(): bool
    {
        return $this->status === PtAppointmentStatus::Cancelled
            && $this->member_reported_at !== null
            && $this->makeups->every(fn (self $makeup) => $makeup->status === PtAppointmentStatus::Cancelled && $makeup->member_reported_at === null);
    }

    /** Báo nghỉ lúc này thì có bị trừ buổi không. */
    public function isLateToReport(): bool
    {
        return $this->starts_at->lte(now()->addHours(config('gym.pt_late_notice_hours')));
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
