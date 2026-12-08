<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\Trainer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn user và current_assignments_count.
 *
 * @mixin Trainer
 */
class TrainerResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'trainer_code' => $this->trainer_code,
            'name' => $this->user->name,
            'email' => $this->user->email,
            'phone' => $this->user->phone,
            'status' => $this->option($this->user->status),
            'specialization' => $this->specialization,
            'experience_years' => $this->experience_years,
            'bio' => $this->bio,
            'members_count' => (int) $this->current_assignments_count,
        ];
    }
}
