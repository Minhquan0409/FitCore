<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Người ghi nhận và lịch sử sửa chỉ trả cho Admin (cần nạp sẵn recorder, latestLog.user).
 *
 * @mixin Attendance
 */
class AttendanceResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        $isAdmin = $request->user()->hasRole(Role::Admin);
        $log = $isAdmin ? $this->latestLog : null;

        return [
            'id' => $this->id,
            'checked_in_at' => $this->checked_in_at->toIso8601String(),
            'checked_out_at' => $this->checked_out_at?->toIso8601String(),
            'duration_minutes' => $this->checked_out_at ? (int) $this->checked_in_at->diffInMinutes($this->checked_out_at) : null,
            'state' => $this->option($this->state()),
            'member' => $this->whenLoaded('member', fn () => [
                'id' => $this->member->id,
                'name' => $this->member->user->name,
                'member_code' => $this->member->member_code,
            ]),
            'recorded_by' => $this->when($isAdmin, fn () => $this->recorder->name),
            'correction' => $this->when($isAdmin, fn () => $log ? [
                'at' => $log->created_at->toIso8601String(),
                'by' => $log->user?->name,
                'reason' => $log->changes['reason'] ?? null,
            ] : null),
        ];
    }
}
