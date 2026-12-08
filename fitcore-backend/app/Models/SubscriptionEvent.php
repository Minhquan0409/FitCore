<?php

namespace App\Models;

use App\Enums\SubscriptionAction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['subscription_id', 'action', 'from_date', 'to_date', 'reason', 'performed_by'])]
class SubscriptionEvent extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'action' => SubscriptionAction::class,
            'from_date' => 'date',
            'to_date' => 'date',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
