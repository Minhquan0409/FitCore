<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\PtSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn member.user, trainer.user.
 *
 * @mixin PtSchedule
 */
class PtScheduleResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'member' => ['id' => $this->member->id, 'name' => $this->member->user->name, 'member_code' => $this->member->member_code],
            'trainer_name' => $this->trainer->user->name,
            'weekdays' => $this->weekdays,
            'start_time' => $this->start_time,
            'duration_minutes' => $this->duration_minutes,
            'starts_on' => $this->starts_on->toDateString(),
            'summary' => $this->summary(),
            'status' => $this->option($this->status),
            'note' => $this->note,
            'reject_reason' => $this->reject_reason,
        ];
    }
}
