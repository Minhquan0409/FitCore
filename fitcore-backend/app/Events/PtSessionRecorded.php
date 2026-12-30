<?php

namespace App\Events;

use App\Models\PtSessionRecord;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Phát khi một buổi PT bị trừ khỏi gói, để hội viên biết và phản hồi nếu ghi nhầm. */
class PtSessionRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public PtSessionRecord $record) {}
}
