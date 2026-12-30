<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Http\Requests\Messages\SendMessageRequest;
use App\Http\Resources\ConversationMessageResource;
use App\Models\Member;
use App\Services\SupportChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Đọc, gửi và đánh dấu đã đọc trong hội thoại của một hội viên; hội viên và Admin dùng chung. */
trait HandlesSupportMessages
{
    private function thread(Request $request, SupportChatService $chat, Member $member, array $extra = []): JsonResponse
    {
        $cursor = $request->validate([
            'after' => ['nullable', 'integer', 'min:0'],
            'before' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = $chat->messages(
            $member,
            isset($cursor['after']) ? (int) $cursor['after'] : null,
            isset($cursor['before']) ? (int) $cursor['before'] : null,
        );

        return response()->json([
            'data' => ConversationMessageResource::collection($result['messages'])->resolve($request),
            'has_more' => $result['has_more'],
            'max_length' => SendMessageRequest::MAX_LENGTH,
            ...$extra,
        ]);
    }

    private function deliver(SendMessageRequest $request, SupportChatService $chat, Member $member): JsonResponse
    {
        $message = $chat->send($member, $request->user(), $request->validated('body'), $request->validated('client_id'));

        return (new ConversationMessageResource($message))->response()->setStatusCode(201);
    }

    private function acknowledge(Request $request, SupportChatService $chat, Member $member, bool $byMember): JsonResponse
    {
        $data = $request->validate(['up_to' => ['required', 'integer', 'min:1']]);
        $chat->markRead($member, $byMember, (int) $data['up_to']);

        return response()->json(null, 204);
    }
}
