<?php

namespace App\Events;

use App\Models\ClassBooking;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Phát khi một chỗ đã đặt bị hủy riêng lẻ. $cause cho biết ai hoặc điều gì dẫn tới việc hủy. */
class ClassBookingCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** Hội viên tự hủy. */
    public const BY_MEMBER = 'member';

    /** Admin hủy chỗ của hội viên. */
    public const BY_STAFF = 'staff';

    /** Gói bộ môn bị hủy hoặc tạm ngưng nên không còn đủ điều kiện giữ chỗ. */
    public const BY_SUBSCRIPTION = 'subscription';

    public function __construct(public ClassBooking $booking, public string $cause) {}
}
