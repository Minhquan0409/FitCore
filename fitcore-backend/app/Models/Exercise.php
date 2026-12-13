<?php

namespace App\Models;

use App\Enums\CatalogStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'muscle_group', 'description', 'instructions', 'status'])]
class Exercise extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => CatalogStatus::class,
        ];
    }

    public function workoutPlanItems(): HasMany
    {
        return $this->hasMany(WorkoutPlanItem::class);
    }
}
