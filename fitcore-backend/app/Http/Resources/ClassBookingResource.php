<?php

namespace App\Http\Resources;

use App\Enums\BookingStatus;
use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\ClassBooking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Danh sách cho nhân viên cần nạp member.user; danh sách của hội viên cần nạp
 * session.gymClass, session.trainer.user. Không trả liên hệ cá nhân của hội viên.
 *
 * @mixin ClassBooking
 */
class ClassBookingResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->option($this->status),
            'booked_at' => $this->booked_at->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'member' => $this->whenLoaded('member', fn () => [
                'id' => $this->member->id,
                'member_code' => $this->member->member_code,
                'name' => $this->member->user->name,
            ]),
            'session' => $this->whenLoaded('session', fn () => [
                'id' => $this->session->id,
                'gym_class' => $this->session->gymClass->name,
                'trainer' => $this->session->trainer->user->name,
                'starts_at' => $this->session->starts_at->toIso8601String(),
                'ends_at' => $this->session->ends_at->toIso8601String(),
                'room' => $this->session->room,
                'status' => $this->option($this->session->status),
                'cancel_deadline' => $this->session->cancelDeadline()->toIso8601String(),
            ]),
            // Chỉ cho biết khả năng tự hủy của hội viên; việc kiểm tra thật nằm ở ClassBookingService.
            'can_cancel' => $this->whenLoaded('session', fn () => $this->status === BookingStatus::Booked
                && $this->session->isOpen()
                && now()->lte($this->session->cancelDeadline())),
        ];
    }
}
