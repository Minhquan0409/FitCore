<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Chat hỗ trợ giữa hội viên và Admin. Quyền theo vai trò do route kiểm tra. */
class SupportChatService
{
    private const PAGE = 30;

    private const NEW_LIMIT = 100;

    /** Thử lại khi database hủy giao dịch do khóa chéo. */
    private const ATTEMPTS = 3;

    /**
     * Tin theo thứ tự cũ trước. Có $after: tin mới hơn mốc (dùng khi hỏi định kỳ).
     * Không có: trang tin mới nhất, hoặc trang cũ hơn $before.
     *
     * @return array{messages: Collection<int, ConversationMessage>, has_more: bool}
     */
    public function messages(Member $member, ?int $after = null, ?int $before = null): array
    {
        $conversation = $member->conversation()->first();

        if (! $conversation) {
            return ['messages' => collect(), 'has_more' => false];
        }

        $query = $conversation->messages()->with('sender');
        $limit = $after === null ? self::PAGE : self::NEW_LIMIT;

        $rows = $after === null
            ? $query->when($before, fn ($query) => $query->where('id', '<', $before))->orderByDesc('id')->limit($limit + 1)->get()
            : $query->where('id', '>', $after)->orderBy('id')->limit($limit + 1)->get();

        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit);

        return ['messages' => $after === null ? $rows->reverse()->values() : $rows, 'has_more' => $hasMore];
    }

    /**
     * Gửi một tin vào hội thoại của $member. Gửi lại cùng $clientId trả về tin đã lưu.
     *
     * @throws ValidationException khi Admin nhắn cho hội viên đã ngừng hoạt động
     */
    public function send(Member $member, User $sender, string $body, string $clientId): ConversationMessage
    {
        return DB::transaction(function () use ($member, $sender, $body, $clientId) {
            // Khóa hội viên để các tin của một hội thoại được ghi lần lượt: id tăng đúng thứ tự xuất hiện,
            // người đang hỏi tin mới theo mốc id không bị sót tin. Khóa này cũng chống tạo hai hội thoại.
            Member::query()->whereKey($member->id)->lockForUpdate()->first();

            $fromMember = $sender->id === $member->user_id;

            if (! $fromMember && ! $member->user()->first()->isActive()) {
                throw ValidationException::withMessages(['body' => 'Hội viên đã ngừng hoạt động, không thể nhắn thêm.']);
            }

            $conversation = $member->conversation()->firstOrCreate();
            $key = ['sender_id' => $sender->id, 'client_id' => $clientId];
            $message = $conversation->messages()->where($key)->first();

            if (! $message) {
                $message = $conversation->messages()->create([...$key, 'from_member' => $fromMember, 'body' => $body]);
                $conversation->update(['last_message_at' => now()]);
            }

            return $message->setRelation('sender', $sender);
        }, self::ATTEMPTS);
    }

    /** Đánh dấu đã đọc đến tin $upTo; mốc chỉ tiến và không vượt quá tin mới nhất đang có. */
    public function markRead(Member $member, bool $byMember, int $upTo): void
    {
        $conversation = $member->conversation()->first();

        if (! $conversation) {
            return;
        }

        $column = $byMember ? 'member_read_id' : 'staff_read_id';
        $upTo = min($upTo, (int) $conversation->messages()->max('id'));

        Conversation::query()->whereKey($conversation->id)->where($column, '<', $upTo)->update([$column => $upTo]);
    }

    public function unreadForMember(Member $member): int
    {
        return $this->unread(fromMember: false, watermark: 'member_read_id')
            ->where('conversations.member_id', $member->id)
            ->count();
    }

    public function unreadForStaff(): int
    {
        return $this->unread(fromMember: true, watermark: 'staff_read_id')->count();
    }

    /** Tin của phía bên kia nằm sau mốc đã đọc. */
    private function unread(bool $fromMember, string $watermark)
    {
        return ConversationMessage::query()
            ->join('conversations', 'conversations.id', '=', 'conversation_messages.conversation_id')
            ->where('conversation_messages.from_member', $fromMember)
            ->whereColumn('conversation_messages.id', '>', "conversations.{$watermark}");
    }
}
