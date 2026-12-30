<?php

namespace App\Events;

use App\Models\PtSchedule;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Phát khi hội viên gửi yêu cầu lịch PT cố định. */
class PtScheduleRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public PtSchedule $schedule) {}
}
