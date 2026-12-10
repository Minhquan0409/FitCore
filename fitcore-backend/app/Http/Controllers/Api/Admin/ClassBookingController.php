<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClassBookingResource;
use App\Models\ClassBooking;
use App\Services\ClassBookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ClassBookingController extends Controller
{
    public function __construct(private ClassBookingService $bookings) {}

    /** Admin hủy chỗ của hội viên (đến lúc buổi học bắt đầu); hội viên được thông báo. */
    public function cancel(Request $request, ClassBooking $booking): ClassBookingResource
    {
        Gate::authorize('cancel', $booking);

        return new ClassBookingResource($this->bookings->cancel($booking, $request->user())->load('member.user'));
    }
}
