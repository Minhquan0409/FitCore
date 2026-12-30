<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesSupportMessages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messages\SendMessageRequest;
use App\Models\Member;
use App\Services\SupportChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Hội thoại của chính hội viên đang đăng nhập với phòng tập; không nhận ID hội viên từ trình duyệt. */
class MySupportMessageController extends Controller
{
    use HandlesSupportMessages;

    public function __construct(private SupportChatService $chat) {}

    public function index(Request $request): JsonResponse
    {
        return $this->thread($request, $this->chat, $this->member($request));
    }

    public function store(SendMessageRequest $request): JsonResponse
    {
        return $this->deliver($request, $this->chat, $this->member($request));
    }

    public function read(Request $request): JsonResponse
    {
        return $this->acknowledge($request, $this->chat, $this->member($request), byMember: true);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $this->chat->unreadForMember($this->member($request))]);
    }

    private function member(Request $request): Member
    {
        return $request->user()->member ?? abort(404);
    }
}
