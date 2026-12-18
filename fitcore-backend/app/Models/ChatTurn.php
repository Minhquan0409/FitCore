<?php

namespace App\Models;

use App\Enums\ChatTurnStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['member_id', 'question', 'reply', 'status', 'tool_calls', 'input_tokens', 'output_tokens'])]
class ChatTurn extends Model
{
    /** Chỉ có created_at: một lượt hỏi không bị sửa sau khi ghi. */
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'status' => ChatTurnStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
