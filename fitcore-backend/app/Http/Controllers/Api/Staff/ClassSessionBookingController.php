<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClassBookingResource;
use App\Models\ClassSession;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Danh sách đặt chỗ của một buổi học: Admin xem mọi buổi, huấn luyện viên chỉ buổi mình phụ trách. */
class ClassSessionBookingController extends Controller
{
    public function index(ClassSession $session): AnonymousResourceCollection
    {
        Gate::authorize('viewBookings', $session);

        return ClassBookingResource::collection(
            $session->bookings()->with('member.user')->orderBy('booked_at')->orderBy('id')->get(),
        );
    }
}
