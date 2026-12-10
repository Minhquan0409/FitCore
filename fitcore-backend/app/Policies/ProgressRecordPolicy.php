<?php

namespace App\Policies;

use App\Models\Member;
use App\Models\ProgressRecord;
use App\Models\User;
use App\Policies\Concerns\ChecksTrainerScope;

/**
 * Admin và huấn luyện viên phụ trách xem, ghi, sửa, xóa số đo. Hội viên xem và ghi số đo của chính mình,
 * không sửa hoặc xóa.
 */
class ProgressRecordPolicy
{
    use ChecksTrainerScope;

    public function viewAny(User $actor, Member $member): bool
    {
        return $this->handles($actor, $member) || $this->owns($actor, $member);
    }

    public function create(User $actor, Member $member): bool
    {
        return $this->handles($actor, $member) || $this->owns($actor, $member);
    }

    public function update(User $actor, ProgressRecord $record): bool
    {
        return $this->handles($actor, $record->member);
    }

    public function delete(User $actor, ProgressRecord $record): bool
    {
        return $this->handles($actor, $record->member);
    }

    private function owns(User $actor, Member $member): bool
    {
        return $actor->member?->id === $member->id;
    }
}
