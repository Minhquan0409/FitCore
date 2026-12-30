<?php

namespace App\Events;

use App\Models\PtAppointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Phát khi hội viên báo nghỉ; trạng thái lịch cho biết báo sớm (đã hủy) hay trễ (vắng). */
class PtAbsenceReported implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public PtAppointment $appointment) {}
}
