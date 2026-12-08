<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AccountService
{
    public function __construct(private SessionRevoker $sessions) {}

    /**
     * Vai trò do nơi gọi quyết định, không lấy từ dữ liệu người dùng gửi lên.
     * Trainer và Member phải được tạo cùng hồ sơ (TrainerService, MemberService).
     */
    public function create(array $data, Role $role): User
    {
        $user = new User($data);
        $user->forceFill(['role' => $role, 'status' => AccountStatus::Active])->save();

        return $user;
    }

    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            $password = $data['password'] ?? null;
            unset($data['password']);

            // Liên kết đặt lại đã gửi tới địa chỉ cũ hoặc cho mật khẩu cũ không còn được dùng.
            if ($password || (isset($data['email']) && $data['email'] !== $user->email)) {
                Password::deleteToken($user);
            }

            $user->fill($data);

            if ($password) {
                $user->password = $password;
            }

            $user->save();

            if ($password) {
                $this->sessions->revoke($user);
            }

            return $user;
        });
    }

    public function changeOwnPassword(User $user, string $password, ?string $keepSessionId): void
    {
        DB::transaction(function () use ($user, $password, $keepSessionId) {
            $user->forceFill(['password' => $password])->save();
            Password::deleteToken($user);
            $this->sessions->revoke($user, $keepSessionId);
        });
    }

    /** @throws ValidationException */
    public function changeStatus(User $user, AccountStatus $status): User
    {
        return DB::transaction(function () use ($user, $status) {
            // Khóa các Admin đang hoạt động trước, để hai Admin không thể khóa lẫn nhau cùng lúc.
            $activeAdminIds = User::query()
                ->where('role', Role::Admin)
                ->where('status', AccountStatus::Active)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            $user = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($user->status === $status) {
                return $user;
            }

            if ($status === AccountStatus::Inactive) {
                $this->ensureCanDeactivate($user, $activeAdminIds->all());
            }

            $user->forceFill(['status' => $status])->save();

            if ($status === AccountStatus::Inactive) {
                Password::deleteToken($user);
                $this->sessions->revoke($user);
                // Hội viên ngừng hoạt động thì kết thúc phân công, lịch sử vẫn giữ.
                $user->member?->currentAssignment()->update(['ended_at' => now()]);
            }

            return $user;
        });
    }

    private function ensureCanDeactivate(User $user, array $activeAdminIds): void
    {
        if ($user->hasRole(Role::Admin) && $activeAdminIds === [$user->getKey()]) {
            $this->reject('Không thể khóa quản trị viên cuối cùng đang hoạt động.');
        }

        if (! $user->hasRole(Role::Trainer) || ! $user->trainer) {
            return;
        }

        if ($user->trainer->currentAssignments()->exists()) {
            $this->reject('Huấn luyện viên còn hội viên đang phụ trách. Hãy kết thúc hoặc chuyển phân công trước.');
        }

        $hasUpcomingSessions = $user->trainer->classSessions()
            ->where('status', ClassSessionStatus::Scheduled)
            ->where('ends_at', '>', now())
            ->exists();

        if ($hasUpcomingSessions) {
            $this->reject('Huấn luyện viên còn buổi học sắp tới. Hãy đổi người phụ trách hoặc hủy buổi trước.');
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['status' => $message]);
    }
}
