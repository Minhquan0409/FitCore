<?php

namespace App\Events;

use App\Models\Attendance;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Phát khi hội viên check-in. */
class AttendanceRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Attendance $attendance) {}
}
