<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\MembershipPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MembershipPlan
 */
class MembershipPlanResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'category' => $this->option($this->category),
            'duration_days' => $this->duration_days,
            'pt_sessions' => $this->pt_sessions,
            'gym_class' => $this->gymClass ? ['id' => $this->gymClass->id, 'name' => $this->gymClass->name] : null,
            // Chuỗi thập phân để không mất chính xác khi qua JSON.
            'price' => $this->price,
            'benefits' => $this->benefits,
            'description' => $this->description,
            'status' => $this->option($this->status),
        ];
    }
}
