<?php

namespace App\Http\Resources;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Một dòng trong danh sách hội thoại của Admin.
 *
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'member' => [
                'id' => $this->member->id,
                'name' => $this->member->user->name,
                'member_code' => $this->member->member_code,
            ],
            'last_message' => [
                'body' => Str::limit($this->latestMessage->body, 80),
                'from_member' => $this->latestMessage->from_member,
            ],
            'unread_count' => (int) $this->unread_count,
            'last_message_at' => $this->last_message_at->toIso8601String(),
        ];
    }
}
