<?php

namespace App\Events;

use App\Models\PtAppointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Phát khi lịch PT bị hủy, do người dùng hoặc tự động; lý do nằm ở cancel_reason. */
class PtAppointmentCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public PtAppointment $appointment) {}
}
