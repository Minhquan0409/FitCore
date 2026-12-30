<?php

namespace App\Models;

use App\Enums\TrainerAttendanceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['trainer_id', 'work_date', 'status', 'check_in', 'note', 'recorded_by'])]
class TrainerAttendance extends Model
{
    protected function casts(): array
    {
        return [
            // Cột chỉ có ngày: lưu và so sánh đúng dạng Y-m-d.
            'work_date' => 'date:Y-m-d',
            'status' => TrainerAttendanceStatus::class,
        ];
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class);
    }
}
