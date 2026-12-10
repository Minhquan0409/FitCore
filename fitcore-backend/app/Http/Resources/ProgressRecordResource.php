<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Models\ProgressRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn recorder.
 *
 * @mixin ProgressRecord
 */
class ProgressRecordResource extends JsonResource
{
    public const MEASURES = ['weight_kg', 'height_cm', 'body_fat_pct', 'muscle_mass_kg', 'chest_cm', 'waist_cm', 'hip_cm'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'recorded_on' => $this->recorded_on->toDateString(),
            ...$this->measures(),
            'training_result' => $this->training_result,
            'note' => $this->note,
            'recorded_by' => $this->when(! $request->user()->hasRole(Role::Member), fn () => $this->recorder->name),
            'edited' => $this->updated_at->gt($this->created_at),
        ];
    }

    /** Số đo dạng số (null khi không đo) để vẽ biểu đồ được. */
    public function measures(): array
    {
        return collect(self::MEASURES)
            ->mapWithKeys(fn (string $field) => [$field => $this->{$field} === null ? null : (float) $this->{$field}])
            ->all();
    }
}
