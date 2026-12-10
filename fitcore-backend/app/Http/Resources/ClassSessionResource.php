<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\ClassSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn gymClass, trainer.user và đếm booked_count (withCount). Hội viên dùng thêm
 * thuộc tính my_booking_id, can_book, unavailable_reason do MyClassSessionController gán.
 *
 * @mixin ClassSession
 */
class ClassSessionResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'gym_class' => ['id' => $this->gymClass->id, 'name' => $this->gymClass->name],
            'trainer' => ['id' => $this->trainer->id, 'name' => $this->trainer->user->name],
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'room' => $this->room,
            'capacity' => $this->capacity,
            'booked_count' => (int) $this->booked_count,
            'status' => $this->option($this->status),
            // Admin được sửa và hủy khi buổi còn mở.
            'open' => $this->isOpen(),
            'my_booking_id' => $this->when($this->resource->offsetExists('can_book'), fn () => $this->my_booking_id),
            'can_book' => $this->when($this->resource->offsetExists('can_book'), fn () => $this->can_book),
            'unavailable_reason' => $this->when($this->resource->offsetExists('can_book'), fn () => $this->unavailable_reason),
        ];
    }
}
