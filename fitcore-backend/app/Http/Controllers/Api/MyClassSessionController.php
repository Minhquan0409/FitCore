<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Api\Concerns\QueriesClassSessions;
use App\Http\Controllers\Controller;
use App\Http\Resources\ClassBookingResource;
use App\Http\Resources\ClassSessionResource;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Services\ClassBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Lịch buổi học sắp tới và việc đặt chỗ của chính hội viên đang đăng nhập; không nhận ID hội viên. */
class MyClassSessionController extends Controller
{
    use QueriesClassSessions;

    public function __construct(private ClassBookingService $bookings) {}

    /** Buổi sắp tới của mọi bộ môn đang áp dụng, kèm việc hội viên đã đặt chưa và có đặt được không. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $member = $request->user()->member ?? abort(404);

        $filters = $request->validate([
            ...$this->rangeRules(),
            'gym_class_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $sessions = $this->inRange($this->sessionQuery(), $filters)
            ->where('status', ClassSessionStatus::Scheduled)
            ->where('starts_at', '>', now())
            ->whereHas('gymClass', fn ($query) => $query->where('status', CatalogStatus::Active))
            ->when($filters['gym_class_id'] ?? null, fn ($query, $id) => $query->where('gym_class_id', $id))
            ->orderBy('starts_at')
            ->paginate(10)
            ->withQueryString();

        // Hai truy vấn cho cả trang, không truy vấn theo từng buổi.
        $myBookings = $member->classBookings()
            ->where('status', BookingStatus::Booked)
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->pluck('id', 'class_session_id');
        $plans = $member->subscriptions()->whereNotNull('gym_class_id')->where('status', SubscriptionStatus::Active)->get();

        $sessions->getCollection()->each(function (ClassSession $session) use ($myBookings, $plans) {
            $covered = $plans->contains(fn ($plan) => $plan->gym_class_id === $session->gym_class_id && $plan->isActiveOn($session->starts_at));
            $reason = match (true) {
                $myBookings->has($session->id) => 'Bạn đã đặt chỗ buổi này.',
                $session->booked_count >= $session->capacity => 'Buổi học đã đủ chỗ.',
                ! $covered => "Cần có gói {$session->gymClass->name} còn hiệu lực vào ngày học.",
                default => null,
            };

            $session->setAttribute('my_booking_id', $myBookings->get($session->id));
            $session->setAttribute('can_book', $reason === null);
            $session->setAttribute('unavailable_reason', $reason);
        });

        return ClassSessionResource::collection($sessions);
    }

    public function book(Request $request, ClassSession $session): JsonResponse
    {
        Gate::authorize('create', ClassBooking::class);

        $booking = $this->bookings->book($request->user()->member ?? abort(404), $session, $request->user());

        return (new ClassBookingResource($booking->load('session.gymClass', 'session.trainer.user')))
            ->response()
            ->setStatusCode(201);
    }
}
