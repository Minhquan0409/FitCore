<?php

namespace App\Events;

use App\Models\PtSchedule;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Phát khi Admin duyệt hoặc từ chối yêu cầu; $appointments là số buổi đã xếp. */
class PtScheduleReviewed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public PtSchedule $schedule, public int $appointments) {}
}
