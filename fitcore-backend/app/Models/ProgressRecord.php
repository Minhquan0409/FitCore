<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['member_id', 'recorded_by', 'recorded_on', 'weight_kg', 'height_cm', 'body_fat_pct', 'muscle_mass_kg', 'chest_cm', 'waist_cm', 'hip_cm', 'training_result', 'note'])]
class ProgressRecord extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'recorded_on' => 'date',
            'weight_kg' => 'decimal:2',
            'height_cm' => 'decimal:1',
            'body_fat_pct' => 'decimal:1',
            'muscle_mass_kg' => 'decimal:2',
            'chest_cm' => 'decimal:1',
            'waist_cm' => 'decimal:1',
            'hip_cm' => 'decimal:1',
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
}
