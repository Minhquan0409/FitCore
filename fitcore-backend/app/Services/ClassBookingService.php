<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\Role;
use App\Events\ClassBooked;
use App\Events\ClassBookingCancelled;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Đặt và hủy chỗ học. Thứ tự khóa: tài khoản hội viên (cùng khóa với gói tập) → buổi học → chỗ đặt.
 * Đếm chỗ luôn diễn ra sau khi khóa dòng buổi học nên không vượt sức chứa khi nhiều người đặt cùng lúc.
 */
class ClassBookingService
{
    /**
     * Cần: tài khoản hoạt động, buổi học còn mở và thuộc bộ môn đang áp dụng, gói đúng bộ môn còn hiệu lực
     * vào ngày học, không trùng giờ với chỗ khác của hội viên, còn chỗ. Đặt lại chỗ đã hủy dùng lại dòng cũ.
     *
     * @throws ValidationException
     */
    public function book(Member $member, ClassSession $session, User $actor): ClassBooking
    {
        return DB::transaction(function () use ($member, $session, $actor) {
            $user = User::query()->lockForUpdate()->findOrFail($member->user_id);

            if (! $user->isActive()) {
                $this->reject('session', 'Tài khoản đã ngừng hoạt động, không thể đặt chỗ.');
            }

            $session = ClassSession::query()->with('gymClass')->lockForUpdate()->findOrFail($session->id);

            if (! $session->isOpen()) {
                $this->reject('session', 'Buổi học đã bắt đầu hoặc đã bị hủy, không thể đặt chỗ.');
            }

            if ($session->gymClass->status !== CatalogStatus::Active) {
                $this->reject('session', 'Bộ môn này đã ngừng áp dụng.');
            }

            if (! $this->hasClassPlan($member, $session)) {
                $this->reject('session', "Bạn cần có gói {$session->gymClass->name} còn hiệu lực vào ngày học để đặt chỗ.");
            }

            $existing = $session->bookings()->where('member_id', $member->id)->lockForUpdate()->first();

            if ($existing?->status === BookingStatus::Booked) {
                $this->reject('session', 'Bạn đã đặt chỗ buổi học này.');
            }

            if ($this->overlappingBookings($member, $session)->exists()) {
                $this->reject('session', 'Bạn đã đặt buổi học khác trùng giờ.');
            }

            if ($member->ptAppointments()->scheduled()->overlapping($session->starts_at, $session->ends_at)->exists()) {
                $this->reject('session', 'Bạn có lịch PT trùng giờ.');
            }

            if ($session->bookings()->where('status', BookingStatus::Booked)->count() >= $session->capacity) {
                $this->reject('session', 'Buổi học đã đủ chỗ.');
            }

            $booking = $existing ?? new ClassBooking(['class_session_id' => $session->id, 'member_id' => $member->id]);
            $booking->forceFill(['status' => BookingStatus::Booked, 'booked_at' => now(), 'cancelled_at' => null])->save();
            $booking->logs()->create(['user_id' => $actor->id, 'action' => 'class_booking.created']);

            ClassBooked::dispatch($booking);

            return $booking;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Hội viên hủy trước giờ học ít nhất `gym.cancel_before_hours` giờ; Admin hủy được đến lúc buổi học bắt đầu.
     * Quyền sở hữu do Policy kiểm tra trước khi gọi.
     *
     * @throws ValidationException
     */
    public function cancel(ClassBooking $booking, User $actor): ClassBooking
    {
        return DB::transaction(function () use ($booking, $actor) {
            $session = ClassSession::query()->lockForUpdate()->findOrFail($booking->class_session_id);
            $booking = ClassBooking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($booking->status !== BookingStatus::Booked) {
                $this->reject('booking', 'Chỗ này đã được hủy trước đó.');
            }

            if (! $session->starts_at->isFuture()) {
                $this->reject('booking', 'Buổi học đã bắt đầu, không thể hủy chỗ.');
            }

            $isMember = $actor->hasRole(Role::Member);
            $hours = config('gym.cancel_before_hours');

            if ($isMember && now()->gt($session->cancelDeadline())) {
                $this->reject('booking', "Chỉ hủy được chỗ trước giờ học ít nhất {$hours} giờ. Hãy liên hệ quầy lễ tân.");
            }

            $cause = $isMember ? ClassBookingCancelled::BY_MEMBER : ClassBookingCancelled::BY_STAFF;
            $this->markCancelled($booking, $actor, $cause);

            return $booking;
        }, SubscriptionService::ATTEMPTS);
    }

    /**
     * Hủy các chỗ sắp tới không còn gói đúng bộ môn che phủ (gói bị hủy hoặc tạm ngưng).
     * Phải gọi bên trong transaction đã khóa tài khoản hội viên.
     */
    public function releaseUncovered(Member $member, User $actor): void
    {
        $bookings = $member->classBookings()
            ->where('status', BookingStatus::Booked)
            ->whereHas('session', fn ($query) => $query
                ->where('status', ClassSessionStatus::Scheduled)
                ->where('starts_at', '>', now()))
            ->with('session')
            ->lockForUpdate()
            ->get();

        foreach ($bookings as $booking) {
            if (! $this->hasClassPlan($member, $booking->session)) {
                $this->markCancelled($booking, $actor, ClassBookingCancelled::BY_SUBSCRIPTION);
            }
        }
    }

    /** Quy tắc điều kiện duy nhất: gói đúng bộ môn đang hiệu lực vào ngày học. */
    public function hasClassPlan(Member $member, ClassSession $session): bool
    {
        return $member->subscriptions()
            ->where('gym_class_id', $session->gym_class_id)
            ->activeOn($session->starts_at)
            ->exists();
    }

    private function overlappingBookings(Member $member, ClassSession $session)
    {
        return $member->classBookings()
            ->where('status', BookingStatus::Booked)
            ->whereHas('session', fn ($query) => $query
                ->where('status', ClassSessionStatus::Scheduled)
                ->whereKeyNot($session->id)
                ->where('starts_at', '<', $session->ends_at)
                ->where('ends_at', '>', $session->starts_at));
    }

    private function markCancelled(ClassBooking $booking, User $actor, string $cause): void
    {
        $booking->forceFill(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()])->save();
        $booking->logs()->create(['user_id' => $actor->id, 'action' => 'class_booking.cancelled', 'changes' => ['cause' => $cause]]);

        ClassBookingCancelled::dispatch($booking, $cause);
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
