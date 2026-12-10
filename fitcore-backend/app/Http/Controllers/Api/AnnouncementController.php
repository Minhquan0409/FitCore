<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendAnnouncementRequest;
use App\Services\AnnouncementService;
use Illuminate\Http\JsonResponse;

class AnnouncementController extends Controller
{
    public function __construct(private AnnouncementService $announcements) {}

    public function __invoke(SendAnnouncementRequest $request): JsonResponse
    {
        $data = $request->validated();

        $count = $this->announcements->send(
            $request->user(), $data['audience'], $data['member_ids'] ?? [], $data['title'], $data['body'],
        );

        return response()->json(['recipients' => $count], 201);
    }
}
