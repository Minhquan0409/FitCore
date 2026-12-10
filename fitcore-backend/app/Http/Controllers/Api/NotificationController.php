<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Thông báo của chính người đăng nhập, mọi vai trò. Truy vấn luôn đi qua quan hệ của người dùng
 * nên không đọc hay đánh dấu được thông báo của người khác (ID lạ trả 404).
 */
class NotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['unread' => ['nullable', 'boolean']]);
        $user = $request->user();

        return NotificationResource::collection(
            $user->notifications()
                ->when($filters['unread'] ?? false, fn ($query) => $query->whereNull('read_at'))
                ->latest()
                ->paginate(15)
                ->withQueryString(),
        )->additional(['unread_count' => $user->unreadNotifications()->count()]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $request->user()->unreadNotifications()->count()]);
    }

    public function read(Request $request, string $notification): NotificationResource
    {
        $record = $request->user()->notifications()->findOrFail($notification);
        $record->markAsRead();

        return new NotificationResource($record);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }
}
