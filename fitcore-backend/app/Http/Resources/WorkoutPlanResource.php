<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\DescribesCarePlan;
use App\Models\WorkoutPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn items.exercise, trainer.user, creator.
 *
 * @mixin WorkoutPlan
 */
class WorkoutPlanResource extends JsonResource
{
    use DescribesCarePlan;

    public function toArray(Request $request): array
    {
        $items = $this->items->sortBy([['day_no', 'asc'], ['position', 'asc']])->values();

        return [
            ...$this->planHeader($request),
            'items' => $items->map(fn ($item) => [
                'id' => $item->id,
                'exercise' => ['id' => $item->exercise->id, 'name' => $item->exercise->name, 'muscle_group' => $item->exercise->muscle_group],
                'day_no' => $item->day_no,
                'sets' => $item->sets,
                'reps' => $item->reps,
                'duration_seconds' => $item->duration_seconds,
                'note' => $item->note,
                'completed_at' => $item->completed_at?->toIso8601String(),
            ]),
            'completed_count' => $items->whereNotNull('completed_at')->count(),
        ];
    }
}
