<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\QueriesClassSessions;
use App\Http\Controllers\Controller;
use App\Http\Resources\ClassBookingResource;
use App\Http\Resources\ClassSessionResource;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Services\ClassBookingService;
use App\Services\MemberClassSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Lịch buổi học sắp tới và việc đặt chỗ của chính hội viên đang đăng nhập; không nhận ID hội viên. */
class MyClassSessionController extends Controller
{
    use QueriesClassSessions;

    public function __construct(private ClassBookingService $bookings, private MemberClassSchedule $schedule) {}

    /** Buổi sắp tới của mọi bộ môn đang áp dụng, kèm việc hội viên đã đặt chưa và có đặt được không. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $member = $request->user()->member ?? abort(404);

        $filters = $request->validate([
            ...$this->rangeRules(),
            'gym_class_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $sessions = $this->schedule
            ->upcoming($filters['from'] ?? null, $filters['to'] ?? null, $filters['gym_class_id'] ?? null)
            ->paginate(10)
            ->withQueryString();

        $this->schedule->annotate($member, $sessions->getCollection());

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
