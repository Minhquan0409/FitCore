<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\PtAppointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn member.user, trainer.user, record. Ghi chú và các cờ thao tác không trả cho hội viên.
 *
 * @mixin PtAppointment
 */
class PtAppointmentResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        $staff = ! $request->user()->hasRole(Role::Member);

        return [
            'id' => $this->id,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'duration_minutes' => (int) $this->starts_at->diffInMinutes($this->ends_at),
            'member' => ['id' => $this->member->id, 'name' => $this->member->user->name, 'member_code' => $this->member->member_code],
            'trainer_name' => $this->trainer->user->name,
            'status' => $this->option($this->status),
            'cancel_reason' => $this->cancel_reason,
            // Buổi đã trừ sau đó được Admin hoàn lại.
            'refunded' => $this->record?->voided_at !== null,
            'note' => $this->when($staff, fn () => $this->note),
            'can_confirm' => $this->when($staff, fn () => $this->isScheduled() && $this->hasStarted()),
            'can_cancel' => $this->when($staff, fn () => $this->isScheduled()),
        ];
    }
}
