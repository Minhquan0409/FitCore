<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\GymClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GymClass
 */
class GymClassResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'status' => $this->option($this->status),
            // Chỉ route quản trị dùng resource này.
            'teaching_fee' => $this->teaching_fee,
            'on_time_bonus' => $this->on_time_bonus,
            // Có khi truy vấn kèm withCount('sessions').
            'sessions_count' => $this->whenCounted('sessions'),
        ];
    }
}
