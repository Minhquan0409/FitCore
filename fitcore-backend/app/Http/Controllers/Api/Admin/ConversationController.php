<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\HandlesSupportMessages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messages\SendMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Models\Conversation;
use App\Models\Member;
use App\Services\SupportChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Hộp thư hỗ trợ của Admin. Hội thoại được định danh theo hội viên. */
class ConversationController extends Controller
{
    use HandlesSupportMessages;

    private const PER_PAGE = 20;

    public function __construct(private SupportChatService $chat) {}

    /** Các hội thoại đã có tin, mới nhất trước. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        $conversations = Conversation::query()
            ->with(['member.user', 'latestMessage'])
            ->withCount(['messages as unread_count' => fn ($query) => $query
                ->where('from_member', true)
                ->whereColumn('conversation_messages.id', '>', 'conversations.staff_read_id')])
            ->whereNotNull('last_message_at')
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query
                ->whereHas('member', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('member_code', '%'.addcslashes($search, '%_\\').'%')
                    ->orWhereHas('user', fn ($query) => $query->search($search)))))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return ConversationResource::collection($conversations);
    }

    public function unreadCount(): JsonResponse
    {
        return response()->json(['unread_count' => $this->chat->unreadForStaff()]);
    }

    /** Tin của một hội viên; hội viên chưa từng nhắn thì danh sách rỗng và Admin có thể mở lời trước. */
    public function messages(Request $request, Member $member): JsonResponse
    {
        $member->load('user');

        return $this->thread($request, $this->chat, $member, ['member' => [
            'id' => $member->id,
            'name' => $member->user->name,
            'member_code' => $member->member_code,
            'active' => $member->user->isActive(),
        ]]);
    }

    public function store(SendMessageRequest $request, Member $member): JsonResponse
    {
        return $this->deliver($request, $this->chat, $member);
    }

    public function read(Request $request, Member $member): JsonResponse
    {
        return $this->acknowledge($request, $this->chat, $member, byMember: false);
    }
}
