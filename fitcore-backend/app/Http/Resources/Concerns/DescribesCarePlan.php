<?php

namespace App\Http\Resources\Concerns;

use App\Enums\Role;
use Illuminate\Http\Request;

/**
 * Phần đầu chung của kế hoạch tập luyện và dinh dưỡng; cần nạp sẵn trainer.user và creator.
 * Thông tin quản lý (trạng thái kế tiếp, người lập) chỉ trả cho Admin và huấn luyện viên.
 */
trait DescribesCarePlan
{
    use FormatsEnum;

    private function planHeader(Request $request): array
    {
        $staff = ! $request->user()->hasRole(Role::Member);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'goal' => $this->goal,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'status' => $this->option($this->status),
            // Các trạng thái được chuyển tới, để giao diện không lặp lại quy tắc vòng đời.
            'next_statuses' => $this->when($staff, fn () => array_map(fn ($status) => $this->option($status), $this->status->transitions())),
            'editable' => $this->when($staff, fn () => $this->status->transitions() !== []),
            'trainer_name' => $this->trainer?->user->name,
            'created_by' => $this->when($staff, fn () => $this->creator->name),
        ];
    }
}
