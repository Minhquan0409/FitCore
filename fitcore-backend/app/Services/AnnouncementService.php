<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\User;
use App\Notifications\InAppNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Thông báo do người dùng soạn. Admin gửi theo nhóm vai trò; huấn luyện viên chỉ gửi được
 * cho hội viên đang được phân công cho mình. Người gửi không nhận lại thông báo của chính mình.
 */
class AnnouncementService
{
    /**
     * @param  'members'|'trainers'|'everyone'|'assigned'|'selected'  $audience
     * @param  list<int>  $memberIds  chỉ dùng với 'selected'
     * @return int số người nhận
     *
     * @throws AuthorizationException khi huấn luyện viên chọn hội viên ngoài phạm vi phụ trách
     */
    public function send(User $sender, string $audience, array $memberIds, string $title, string $body): int
    {
        $recipients = $sender->hasRole(Role::Admin)
            ? $this->adminRecipients($sender, $audience)
            : $this->trainerRecipients($sender, $audience, $memberIds);

        Notification::send($recipients, new InAppNotification(InAppNotification::KIND_ANNOUNCEMENT, $title, $body, '/notifications', $sender->name));

        ActivityLog::create([
            'user_id' => $sender->id,
            'action' => 'announcement.sent',
            'changes' => ['audience' => $audience, 'recipients' => $recipients->count(), 'title' => $title],
        ]);

        return $recipients->count();
    }

    /** @return Collection<int, User> */
    private function adminRecipients(User $sender, string $audience): Collection
    {
        $roles = match ($audience) {
            'members' => [Role::Member],
            'trainers' => [Role::Trainer],
            default => [Role::Member, Role::Trainer],
        };

        return User::query()
            ->whereIn('role', $roles)
            ->where('status', AccountStatus::Active)
            ->whereKeyNot($sender->id)
            ->get();
    }

    /** @return Collection<int, User> */
    private function trainerRecipients(User $sender, string $audience, array $memberIds): Collection
    {
        $trainer = $sender->trainer ?? throw new AuthorizationException;

        $assigned = Member::query()
            ->with('user')
            ->whereHas('currentAssignment', fn ($query) => $query->where('trainer_id', $trainer->id))
            ->whereHas('user', fn ($query) => $query->where('status', AccountStatus::Active))
            ->get()
            ->keyBy('id');

        if ($audience === 'selected') {
            if (array_diff($memberIds, $assigned->keys()->all()) !== []) {
                throw new AuthorizationException('Bạn chỉ gửi được thông báo cho hội viên đang được phân công.');
            }

            $assigned = $assigned->only($memberIds);
        }

        return $assigned->map->user->values();
    }
}
