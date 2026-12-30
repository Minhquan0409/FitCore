<?php

namespace App\Models;

use App\Enums\ClassSessionStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['gym_class_id', 'trainer_id', 'starts_at', 'ends_at', 'room', 'capacity', 'status'])]
class ClassSession extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'capacity' => 'integer',
            'status' => ClassSessionStatus::class,
            'teaching_fee' => 'integer',
            'on_time_bonus' => 'integer',
            'trainer_late' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Chụp đơn giá của bộ môn vào buổi học, để mọi cách tạo buổi đều có giá.
        static::saving(function (ClassSession $session) {
            if (! $session->exists ? $session->teaching_fee === null : $session->isDirty('gym_class_id')) {
                $class = GymClass::query()->find($session->gym_class_id);
                $session->teaching_fee = $class?->teaching_fee;
                $session->on_time_bonus = $class?->on_time_bonus;
            }
        });
    }

    public function gymClass(): BelongsTo
    {
        return $this->belongsTo(GymClass::class);
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(ClassBooking::class);
    }

    public function logs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject');
    }

    /** Hạn chót để hội viên tự hủy chỗ. */
    public function cancelDeadline(): CarbonInterface
    {
        return $this->starts_at->copy()->subHours(config('gym.cancel_before_hours'));
    }

    /** Buổi đã lên lịch và chưa bắt đầu: còn nhận đặt chỗ, còn sửa và hủy được. */
    public function isOpen(): bool
    {
        return $this->status === ClassSessionStatus::Scheduled && $this->starts_at->isFuture();
    }
}
