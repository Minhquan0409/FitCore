<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Enums\ClassSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ClassBookingResource;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Services\ClassBookingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Chỗ đã đặt của chính hội viên đang đăng nhập. */
class MyClassBookingController extends Controller
{
    public function __construct(private ClassBookingService $bookings) {}

    /** scope=upcoming (mặc định): chỗ còn hiệu lực của buổi chưa bắt đầu. scope=history: phần còn lại. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $member = $request->user()->member ?? abort(404);
        $scope = $request->validate(['scope' => ['nullable', Rule::in(['upcoming', 'history'])]])['scope'] ?? 'upcoming';

        $upcoming = fn ($query) => $query
            ->where('status', BookingStatus::Booked)
            ->whereHas('session', fn ($query) => $query->where('status', ClassSessionStatus::Scheduled)->where('starts_at', '>', now()));

        $query = $member->classBookings()->with('session.gymClass', 'session.trainer.user');

        $query = $scope === 'upcoming'
            ? $upcoming($query)->orderBy(
                ClassSession::select('starts_at')->whereColumn('class_sessions.id', 'class_bookings.class_session_id'),
            )
            : $query->whereNot($upcoming)->orderByDesc(
                ClassSession::select('starts_at')->whereColumn('class_sessions.id', 'class_bookings.class_session_id'),
            );

        return ClassBookingResource::collection($query->paginate(10)->withQueryString());
    }

    public function cancel(Request $request, ClassBooking $booking): ClassBookingResource
    {
        Gate::authorize('cancel', $booking);

        return new ClassBookingResource(
            $this->bookings->cancel($booking, $request->user())->load('session.gymClass', 'session.trainer.user'),
        );
    }
}
