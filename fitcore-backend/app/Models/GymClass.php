<?php

namespace App\Models;

use App\Enums\CatalogStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'status', 'teaching_fee', 'on_time_bonus'])]
class GymClass extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => CatalogStatus::class,
            'teaching_fee' => 'integer',
            'on_time_bonus' => 'integer',
        ];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }
}
