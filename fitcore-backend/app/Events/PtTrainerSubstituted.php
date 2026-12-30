<?php

namespace App\Events;

use App\Models\PtAppointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Phát khi một buổi PT đổi người dạy: $previousTrainerId là người dạy trước đó,
 * $originalTrainerId là huấn luyện viên chính của buổi.
 */
class PtTrainerSubstituted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public PtAppointment $appointment, public int $previousTrainerId, public int $originalTrainerId) {}
}
