<?php

namespace App\Events;

use App\Models\ClassSession;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Phát khi Admin hủy một buổi học; $memberIds là các hội viên đang giữ chỗ lúc hủy. */
class ClassSessionCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** @param  list<int>  $memberIds */
    public function __construct(public ClassSession $session, public array $memberIds, public string $reason) {}
}
