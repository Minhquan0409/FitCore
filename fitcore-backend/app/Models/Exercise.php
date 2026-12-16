<?php

namespace App\Models;

use App\Enums\CatalogStatus;
use App\Support\YouTube;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'muscle_group', 'description', 'instructions', 'video_url', 'status'])]
class Exercise extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => CatalogStatus::class,
        ];
    }

    protected function videoId(): Attribute
    {
        return Attribute::get(fn (): ?string => YouTube::videoId($this->video_url));
    }

    public function workoutPlanItems(): HasMany
    {
        return $this->hasMany(WorkoutPlanItem::class);
    }
}
