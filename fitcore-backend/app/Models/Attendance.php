<?php

namespace App\Models;

use App\Enums\AttendanceState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

#[Fillable(['member_id', 'checked_in_at', 'checked_out_at', 'recorded_by'])]
class Attendance extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** Nhật ký các lần Admin nhập hoặc sửa giờ ra. */
    public function logs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject');
    }

    public function latestLog(): MorphOne
    {
        return $this->morphOne(ActivityLog::class, 'subject')->latestOfMany();
    }

    /** Lượt chưa check-out chỉ tính là đang tập trong ngày vào; sang ngày khác là quên check-out. */
    public function state(): AttendanceState
    {
        if ($this->checked_out_at !== null) {
            return AttendanceState::Completed;
        }

        return $this->checked_in_at->gte(today()) ? AttendanceState::Inside : AttendanceState::Forgotten;
    }

    /** Cùng quy tắc với state(), dùng cho truy vấn. */
    #[Scope]
    protected function inState(Builder $query, AttendanceState $state): void
    {
        match ($state) {
            AttendanceState::Completed => $query->whereNotNull('checked_out_at'),
            AttendanceState::Inside => $query->whereNull('checked_out_at')->where('checked_in_at', '>=', today()),
            AttendanceState::Forgotten => $query->whereNull('checked_out_at')->where('checked_in_at', '<', today()),
        };
    }
}
