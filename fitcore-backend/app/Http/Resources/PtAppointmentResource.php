<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Http\Resources\Concerns\FormatsEnum;
use App\Models\PtAppointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cần nạp sẵn member.user, trainer.user, originalTrainer.user, record, makeups; với nhân viên thêm
 * member.currentAssignment. Ghi chú và cờ thao tác của nhân viên không trả cho hội viên.
 *
 * @mixin PtAppointment
 */
class PtAppointmentResource extends JsonResource
{
    use FormatsEnum;

    public function toArray(Request $request): array
    {
        $staff = ! $request->user()->hasRole(Role::Member);
        $admin = $request->user()->hasRole(Role::Admin);
        // Cùng quy tắc với PtAppointmentPolicy, tính trên dữ liệu đã nạp để không truy vấn từng dòng.
        $assigned = $staff && ($admin || $this->member->currentAssignment?->trainer_id === $request->user()->trainer?->id);
        $teaches = $staff && ($admin || ($this->trainer_id === $request->user()->trainer?->id && ($this->isSubstituted() || $assigned)));

        return [
            'id' => $this->id,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'duration_minutes' => (int) $this->starts_at->diffInMinutes($this->ends_at),
            'member' => ['id' => $this->member->id, 'name' => $this->member->user->name, 'member_code' => $this->member->member_code],
            'trainer_name' => $this->trainer->user->name,
            // Tên huấn luyện viên chính khi buổi này có người dạy thay.
            'substitute_for' => $this->originalTrainer?->user->name,
            'status' => $this->option($this->status),
            'cancel_reason' => $this->cancel_reason,
            // Buổi đã trừ sau đó được Admin hoàn lại.
            'refunded' => $this->record?->voided_at !== null,
            'is_makeup' => $this->makeup_of_id !== null,
            'reported' => $this->member_reported_at !== null,
            // Đã báo nghỉ sớm, đang chờ xếp buổi bù.
            'needs_makeup' => $this->awaitsMakeup(),
            'can_report_absence' => $this->when(! $staff, fn () => $this->isScheduled() && ! $this->hasStarted()),
            'report_deducts' => $this->when(! $staff, fn () => $this->isLateToReport()),
            // Có thể là chuyện riêng của huấn luyện viên nên không trả cho hội viên.
            'substitute_reason' => $this->when($staff, fn () => $this->substitute_reason),
            'note' => $this->when($staff, fn () => $this->note),
            'can_confirm' => $this->when($staff, fn () => $teaches && $this->isScheduled() && $this->hasStarted()),
            'can_cancel' => $this->when($staff, fn () => $teaches && $this->isScheduled()),
            'can_substitute' => $this->when($staff, fn () => $admin && $this->isScheduled()),
            // Người dạy thay không được mở hồ sơ hội viên và không xếp buổi bù.
            'can_view_member' => $this->when($staff, fn () => $assigned),
            'can_schedule_makeup' => $this->when($staff, fn () => $assigned && $this->awaitsMakeup()),
        ];
    }
}
