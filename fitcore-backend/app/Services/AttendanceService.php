<?php

namespace App\Services;

use App\Enums\AttendanceState;
use App\Enums\SubscriptionStatus;
use App\Events\AttendanceRecorded;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Điểm danh. Mọi thao tác đi qua khóa tài khoản hội viên, cùng khóa với gói tập và thanh toán,
 * nên không check-in trùng và không check-in chen vào lúc gói đang bị tạm ngưng hoặc hủy.
 */
class AttendanceService
{
    public function __construct(private SubscriptionService $subscriptions) {}

    /**
     * Cần trong giờ mở cửa, tài khoản hoạt động, gói còn hiệu lực hôm nay và không có lượt nào đang mở trong ngày.
     *
     * @throws ValidationException
     */
    public function checkIn(Member $member, User $actor): Attendance
    {
        return DB::transaction(function () use ($member, $actor) {
            $time = now()->format('H:i');

            if ($time < config('gym.opens_at') || $time >= config('gym.closes_at')) {
                $this->reject('member', sprintf('Phòng tập chỉ nhận check-in từ %s đến %s.', config('gym.opens_at'), config('gym.closes_at')));
            }

            if (! $this->subscriptions->lockAccount($member)->isActive()) {
                $this->reject('member', 'Hội viên đã ngừng hoạt động, không thể check-in.');
            }

            if (! $member->subscriptions()->grantsEntry()->exists()) {
                $this->reject('member', $this->ineligibleReason($member));
            }

            if ($member->attendances()->inState(AttendanceState::Inside)->exists()) {
                $this->reject('member', 'Hội viên đã check-in và chưa check-out.');
            }

            $attendance = $member->attendances()->create([
                'checked_in_at' => now(),
                'recorded_by' => $actor->id,
            ]);

            AttendanceRecorded::dispatch($attendance);

            return $attendance;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Ghi giờ ra là thời điểm hiện tại, chỉ cho lượt vào trong ngày. Vẫn được sau giờ đóng cửa.
     *
     * @throws ValidationException
     */
    public function checkOut(Attendance $attendance): Attendance
    {
        return $this->change($attendance, function (Attendance $attendance) {
            match ($attendance->state()) {
                AttendanceState::Completed => $this->reject('attendance', 'Lượt này đã check-out.'),
                AttendanceState::Forgotten => $this->reject('attendance', 'Lượt này từ ngày trước. Hãy nhập giờ ra thực tế kèm lý do.'),
                AttendanceState::Inside => $attendance->update(['checked_out_at' => now()]),
            };
        });
    }

    /**
     * Admin nhập hoặc sửa giờ ra; giờ vào giữ nguyên. Giá trị cũ, mới và lý do được lưu vết.
     *
     * @throws ValidationException
     */
    public function correct(Attendance $attendance, CarbonInterface $checkedOutAt, string $reason, User $actor): Attendance
    {
        return $this->change($attendance, function (Attendance $attendance) use ($checkedOutAt, $reason, $actor) {
            if ($checkedOutAt->lt($attendance->checked_in_at)) {
                $this->reject('checked_out_at', 'Giờ ra phải sau giờ vào.');
            }

            if ($checkedOutAt->gt(now())) {
                $this->reject('checked_out_at', 'Giờ ra không được ở tương lai.');
            }

            if (! $checkedOutAt->isSameDay($attendance->checked_in_at)) {
                $this->reject('checked_out_at', 'Giờ ra phải cùng ngày với giờ vào.');
            }

            if ($checkedOutAt->format('H:i') > config('gym.closes_at')) {
                $this->reject('checked_out_at', 'Giờ ra không được sau giờ đóng cửa '.config('gym.closes_at').'.');
            }

            $overlapping = Attendance::query()
                ->where('member_id', $attendance->member_id)
                ->where('checked_in_at', '>', $attendance->checked_in_at)
                ->where('checked_in_at', '<', $checkedOutAt)
                ->exists();

            if ($overlapping) {
                $this->reject('checked_out_at', 'Giờ ra chồng lên lượt check-in kế tiếp của hội viên.');
            }

            $previous = $attendance->checked_out_at;
            $attendance->update(['checked_out_at' => $checkedOutAt]);

            $attendance->logs()->create([
                'user_id' => $actor->id,
                'action' => 'attendance.corrected',
                'changes' => [
                    'from' => $previous?->toIso8601String(),
                    'to' => $checkedOutAt->toIso8601String(),
                    'reason' => $reason,
                ],
            ]);
        });
    }

    /** Sửa một lượt đã có: khóa tài khoản rồi đọc lại bản ghi mới nhất. */
    private function change(Attendance $attendance, Closure $apply): Attendance
    {
        $member = $attendance->member;

        return DB::transaction(function () use ($attendance, $member, $apply) {
            $this->subscriptions->lockAccount($member);
            $attendance = Attendance::query()->lockForUpdate()->findOrFail($attendance->id);

            $apply($attendance);

            return $attendance;
        }, SubscriptionService::ATTEMPTS);
    }

    private function ineligibleReason(Member $member): string
    {
        if ($member->subscriptions()->activeOn()->exists()) {
            return 'Gói PT đã dùng hết buổi, không còn quyền vào tập.';
        }

        if ($this->subscriptions->hasSuspension($member->id)) {
            return 'Gói tập đang tạm ngưng, hãy mở lại trước khi check-in.';
        }

        if ($member->subscriptions()->where('status', SubscriptionStatus::Pending)->exists()) {
            return 'Không có gói còn hiệu lực. Hội viên có đăng ký đang chờ thanh toán.';
        }

        return 'Hội viên không có gói tập còn hiệu lực hôm nay.';
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
