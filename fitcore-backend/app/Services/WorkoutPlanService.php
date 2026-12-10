<?php

namespace App\Services;

use App\Enums\CatalogStatus;
use App\Models\Exercise;
use App\Models\WorkoutPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kế hoạch tập luyện; dòng con là các bài tập theo ngày. */
class WorkoutPlanService extends CarePlanService
{
    protected function planClass(): string
    {
        return WorkoutPlan::class;
    }

    protected function children(Model $plan): HasMany
    {
        return $plan->items();
    }

    protected function childAttributes(array $row, int $position): array
    {
        return [
            'exercise_id' => $row['exercise_id'],
            'day_no' => $row['day_no'],
            'position' => $position,
            'sets' => $row['sets'] ?? null,
            'reps' => $row['reps'] ?? null,
            'duration_seconds' => $row['duration_seconds'] ?? null,
            'note' => $row['note'] ?? null,
        ];
    }

    /** Bài tập đã ngừng áp dụng chỉ được giữ ở dòng đã có, không thêm mới. */
    protected function checkChildren(?Model $plan, array $rows): void
    {
        $kept = $plan ? $plan->items()->pluck('exercise_id')->all() : [];
        $requested = array_values(array_diff(array_unique(array_column($rows, 'exercise_id')), $kept));

        $inactive = Exercise::query()->whereKey($requested)->where('status', '!=', CatalogStatus::Active)->exists();

        if ($inactive) {
            $this->reject('items', 'Có bài tập đã ngừng áp dụng, hãy chọn bài tập khác.');
        }
    }

    /** Đổi bài tập thì dấu hoàn thành của bài cũ không còn đúng. */
    protected function updatedChildAttributes(Model $child, array $attributes): array
    {
        return $child->exercise_id === (int) $attributes['exercise_id'] ? $attributes : [...$attributes, 'completed_at' => null];
    }
}
