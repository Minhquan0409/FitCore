<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mỗi hội viên có tối đa một Trainer tại một thời điểm; lịch sử phân công không bị xóa.
 */
class TrainerAssignmentService
{
    /** Thử lại khi database hủy giao dịch do khóa chéo. */
    private const ATTEMPTS = 3;

    public function __construct(private ActivityLogger $activity, private PtAppointmentCoverage $appointments) {}

    /** @throws ValidationException */
    public function assign(Member $member, Trainer $trainer, User $actor): TrainerAssignment
    {
        return DB::transaction(function () use ($member, $trainer, $actor) {
            // Khóa hai tài khoản: không thể khóa tài khoản hoặc phân công khác chen vào giữa chừng.
            $users = $this->lockUsers([$member->user_id, $trainer->user_id]);

            if ($users[$member->user_id]->status !== AccountStatus::Active) {
                $this->reject('Hội viên đã ngừng hoạt động, không thể phân công.');
            }

            if ($users[$trainer->user_id]->status !== AccountStatus::Active) {
                $this->reject('Huấn luyện viên đã ngừng hoạt động, không thể phân công.');
            }

            $current = $member->currentAssignment()->with('trainer.user')->first();

            if ($current?->trainer_id === $trainer->id) {
                $this->reject('Hội viên đang do huấn luyện viên này phụ trách.');
            }

            $now = now();
            $current?->update(['ended_at' => $now]);

            if ($current) {
                $this->appointments->releaseUpcoming($member, 'Đổi huấn luyện viên phụ trách.', $actor);
            }

            $assignment = TrainerAssignment::create([
                'trainer_id' => $trainer->id,
                'member_id' => $member->id,
                'assigned_by' => $actor->id,
                'started_at' => $now,
            ]);

            $this->activity->record('trainer.assigned', $member, [
                ...($current ? ['before' => ['trainer' => $current->trainer->user->name]] : []),
                'after' => ['trainer' => $users[$trainer->user_id]->name],
            ], $actor);

            return $assignment;
        }, self::ATTEMPTS);
    }

    /** @throws ValidationException */
    public function end(Member $member): void
    {
        DB::transaction(function () use ($member) {
            $this->lockUsers([$member->user_id]);

            $current = $member->currentAssignment()->with('trainer.user')->first();

            if (! $current) {
                $this->reject('Hội viên chưa được phân công huấn luyện viên.');
            }

            $current->update(['ended_at' => now()]);
            $this->appointments->releaseUpcoming($member, 'Kết thúc phân công huấn luyện viên.');
            $this->activity->record('trainer.unassigned', $member, ['before' => ['trainer' => $current->trainer->user->name]]);
        }, self::ATTEMPTS);
    }

    /** Khóa theo thứ tự id để hai giao dịch không chờ lẫn nhau. */
    private function lockUsers(array $ids): Collection
    {
        return User::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['trainer_id' => $message]);
    }
}
