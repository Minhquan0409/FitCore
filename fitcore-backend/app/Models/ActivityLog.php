<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['user_id', 'action', 'subject_type', 'subject_id', 'changes'])]
class ActivityLog extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // Lấy từ request chứ không nhận từ dữ liệu truyền vào; chạy bằng lệnh thì không có IP.
        static::creating(function (ActivityLog $log) {
            $log->ip_address = request()->ip();
        });
    }

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
