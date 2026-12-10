<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Member;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Kiểm tra lại, trong transaction, điều kiện để chăm sóc một hội viên (kế hoạch, tiến độ).
 * Policy đã kiểm tra trước khi vào Service; đọc lại sau khi khóa vì phân công hoặc tài khoản
 * có thể vừa thay đổi.
 */
class MemberCareGuard
{
    public function __construct(private SubscriptionService $subscriptions) {}

    /**
     * Khóa tài khoản hội viên (cùng khóa với gói tập và phân công) rồi kiểm tra.
     *
     * @throws ValidationException
     */
    public function lock(Member $member, User $actor, bool $requireActive = true): void
    {
        $account = $this->subscriptions->lockAccount($member);

        if ($requireActive && ! $account->isActive()) {
            $this->reject('Hội viên đã ngừng hoạt động.');
        }

        if ($actor->hasRole(Role::Trainer)) {
            $trainerId = $member->currentAssignment()->value('trainer_id');

            if ($trainerId === null || $trainerId !== $actor->trainer?->id) {
                $this->reject('Hội viên không còn được phân công cho bạn.');
            }
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['member' => $message]);
    }
}
