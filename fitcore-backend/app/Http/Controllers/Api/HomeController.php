<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MembershipPlanResource;
use App\Models\ClassSession;
use App\Models\Trainer;
use App\Services\HomePageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Trang chủ công khai: trả đúng các trường được phép cho khách chưa đăng nhập xem. */
class HomeController extends Controller
{
    public function __invoke(Request $request, HomePageService $home): JsonResponse
    {
        $plans = $home->plans();
        $classes = $home->gymClasses();

        return response()->json([
            'stats' => [
                'trainers' => $home->trainerCount(),
                'gym_classes' => $classes->count(),
                'plans' => $plans->count(),
            ],
            'plans' => MembershipPlanResource::collection($plans)->resolve($request),
            'gym_classes' => $classes->toArray(),
            'trainers' => $home->trainers()->map(fn (Trainer $trainer) => [
                'id' => $trainer->id,
                'name' => $trainer->user->name,
                'specialization' => $trainer->specialization,
                'experience_years' => $trainer->experience_years,
                'bio' => $trainer->bio,
            ])->all(),
            'sessions' => $home->upcomingSessions()->map(fn (ClassSession $session) => [
                'id' => $session->id,
                'gym_class' => $session->gymClass->name,
                'trainer' => $session->trainer->user->name,
                'starts_at' => $session->starts_at->toIso8601String(),
                'ends_at' => $session->ends_at->toIso8601String(),
                'room' => $session->room,
                'seats_left' => max(0, $session->capacity - (int) $session->booked_count),
            ])->all(),
        ]);
    }
}
