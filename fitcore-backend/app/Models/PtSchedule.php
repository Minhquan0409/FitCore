<?php

namespace App\Models;

use App\Enums\PtScheduleStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Khung giờ PT cố định hằng tuần. Trạng thái chỉ đổi qua PtScheduleService và PtAppointmentCoverage. */
#[Fillable(['member_id', 'trainer_id', 'weekdays', 'start_time', 'duration_minutes', 'starts_on', 'note'])]
class PtSchedule extends Model
{
    private const DAY_NAMES = [1 => 'Thứ 2', 2 => 'Thứ 3', 3 => 'Thứ 4', 4 => 'Thứ 5', 5 => 'Thứ 6', 6 => 'Thứ 7', 7 => 'Chủ nhật'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => PtScheduleStatus::class,
            'weekdays' => 'array',
            'duration_minutes' => 'integer',
            'starts_on' => 'date',
            'reviewed_at' => 'datetime',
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

    public function appointments(): HasMany
    {
        return $this->hasMany(PtAppointment::class);
    }

    /** "Thứ 2, Thứ 4, Thứ 6 lúc 16:00 (60 phút)". */
    public function summary(): string
    {
        $days = implode(', ', array_map(fn (int $day) => self::DAY_NAMES[$day], $this->weekdays));

        return "{$days} lúc {$this->start_time} ({$this->duration_minutes} phút)";
    }
}
