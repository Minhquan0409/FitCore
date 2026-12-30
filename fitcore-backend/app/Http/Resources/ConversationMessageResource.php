<?php

namespace App\Http\Resources;

use App\Models\ConversationMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ConversationMessage
 */
class ConversationMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'from_member' => $this->from_member,
            'mine' => $this->sender_id === $request->user()->id,
            'sender' => $this->sender->name,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
