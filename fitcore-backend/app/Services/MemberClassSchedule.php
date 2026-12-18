<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\SubscriptionStatus;
use App\Models\ClassSession;
use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Lịch buổi học sắp tới dưới góc nhìn của một hội viên: buổi nào đặt được, vì sao không.
 * Trang Lớp học và trợ lý chat cùng dùng lớp này nên luôn cho cùng một câu trả lời.
 */
class MemberClassSchedule
{
    /**
     * Buổi còn lên lịch, chưa bắt đầu, thuộc bộ môn đang áp dụng; sớm nhất trước.
     * $from, $to dạng Y-m-d theo múi giờ ứng dụng (cả ngày cuối được tính).
     *
     * @param  int|list<int>|null  $gymClassIds
     */
    public function upcoming(?string $from = null, ?string $to = null, int|array|null $gymClassIds = null): Builder
    {
        return ClassSession::query()
            ->with(['gymClass', 'trainer.user'])
            ->withCount(['bookings as booked_count' => fn ($query) => $query->where('status', BookingStatus::Booked)])
            ->where('status', ClassSessionStatus::Scheduled)
            ->where('starts_at', '>', now())
            ->whereHas('gymClass', fn ($query) => $query->where('status', CatalogStatus::Active))
            ->when($from, fn ($query, $from) => $query->where('starts_at', '>=', Carbon::createFromFormat('Y-m-d', $from)->startOfDay()))
            ->when($to, fn ($query, $to) => $query->where('starts_at', '<', Carbon::createFromFormat('Y-m-d', $to)->startOfDay()->addDay()))
            ->when($gymClassIds, fn ($query, $ids) => $query->whereIn('gym_class_id', (array) $ids))
            ->orderBy('starts_at')
            ->orderBy('id');
    }

    /**
     * Gán my_booking_id, can_book, unavailable_reason cho từng buổi. Hai truy vấn cho cả danh sách,
     * không truy vấn theo từng buổi. Cần nạp sẵn gymClass và đếm booked_count (xem upcoming()).
     *
     * @param  Collection<int, ClassSession>  $sessions
     */
    public function annotate(Member $member, Collection $sessions): void
    {
        $myBookings = $member->classBookings()
            ->where('status', BookingStatus::Booked)
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->pluck('id', 'class_session_id');
        $plans = $member->subscriptions()->whereNotNull('gym_class_id')->where('status', SubscriptionStatus::Active)->get();

        $sessions->each(function (ClassSession $session) use ($myBookings, $plans) {
            $covered = $plans->contains(fn ($plan) => $plan->gym_class_id === $session->gym_class_id && $plan->isActiveOn($session->starts_at));

            $reason = match (true) {
                $myBookings->has($session->id) => 'Bạn đã đặt chỗ buổi này.',
                $session->booked_count >= $session->capacity => 'Buổi học đã đủ chỗ.',
                ! $covered => "Cần có gói {$session->gymClass->name} còn hiệu lực vào ngày học.",
                default => null,
            };

            $session->setAttribute('my_booking_id', $myBookings->get($session->id));
            $session->setAttribute('can_book', $reason === null);
            $session->setAttribute('unavailable_reason', $reason);
        });
    }
}
