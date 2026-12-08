<?php

namespace App\Models;

use App\Enums\CatalogStatus;
use App\Enums\PlanCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'category', 'duration_days', 'pt_sessions', 'gym_class_id', 'price', 'benefits', 'description', 'status'])]
class MembershipPlan extends Model
{
    use HasFactory;

    protected $attributes = ['category' => 'gym'];

    protected function casts(): array
    {
        return [
            'category' => PlanCategory::class,
            'duration_days' => 'integer',
            'pt_sessions' => 'integer',
            'price' => 'decimal:2',
            'status' => CatalogStatus::class,
        ];
    }

    public function gymClass(): BelongsTo
    {
        return $this->belongsTo(GymClass::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** Thứ tự hiển thị danh mục: Gym, PT, Combo, lớp bộ môn; trong mỗi loại theo thời hạn rồi giá. */
    #[Scope]
    protected function catalogOrder(Builder $query): void
    {
        $query->orderByRaw("field(category, 'gym', 'pt', 'combo', 'class')")
            ->orderBy('duration_days')
            ->orderBy('price')
            ->orderBy('id');
    }
}
