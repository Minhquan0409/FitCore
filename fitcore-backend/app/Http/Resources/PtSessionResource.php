<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Models\PtSessionRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn subscription, trainer.user, recorder, voider, appointment. Ghi chú, người ghi và lý do hoàn
 * không trả cho hội viên.
 *
 * @mixin PtSessionRecord
 */
class PtSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $staff = ! $request->user()->hasRole(Role::Member);

        return [
            'id' => $this->id,
            'performed_at' => $this->performed_at->toIso8601String(),
            'plan_name' => $this->subscription->plan_name,
            'trainer_name' => $this->trainer?->user->name,
            // Trừ do vắng hoặc báo nghỉ trễ, không phải buổi đã tập.
            'missed' => $this->isMissed(),
            'note' => $this->when($staff, fn () => $this->note),
            'recorded_by' => $this->when($staff, fn () => $this->recorder->name),
            'voided' => $this->voided_at ? [
                'at' => $this->voided_at->toIso8601String(),
                'by' => $this->when($staff, fn () => $this->voider?->name),
                'reason' => $this->when($staff, fn () => $this->void_reason),
            ] : null,
            'can_void' => $this->when($request->user()->hasRole(Role::Admin), fn () => $this->voided_at === null),
        ];
    }
}
