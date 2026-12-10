<?php

namespace App\Events;

use App\Models\ClassBooking;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Phát khi hội viên đặt chỗ thành công (kể cả đặt lại chỗ đã hủy). */
class ClassBooked implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public ClassBooking $booking) {}
}
