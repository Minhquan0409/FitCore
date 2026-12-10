<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\BookingStatus;
use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\MembershipPlan;
use App\Models\Trainer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Dữ liệu cho Trang chủ công khai. Ai cũng đọc được, nên chỉ lấy thông tin giới thiệu phòng tập:
 * không có liên hệ của huấn luyện viên và không có bất kỳ dữ liệu nào về hội viên.
 */
class HomePageService
{
    private const TRAINER_LIMIT = 8;

    private const SESSION_LIMIT = 4;

    /** Gói đang bán; gói theo bộ môn đã ngừng áp dụng thì không giới thiệu. */
    public function plans(): Collection
    {
        return MembershipPlan::query()
            ->with('gymClass')
            ->where('status', CatalogStatus::Active)
            ->where(fn (Builder $query) => $query
                ->whereNull('gym_class_id')
                ->orWhereHas('gymClass', fn (Builder $query) => $query->where('status', CatalogStatus::Active)))
            ->catalogOrder()
            ->get();
    }

    public function gymClasses(): Collection
    {
        return GymClass::query()->where('status', CatalogStatus::Active)->orderBy('name')->get(['id', 'name', 'description']);
    }

    /** Huấn luyện viên đang hoạt động, nhiều kinh nghiệm xếp trước. */
    public function trainers(): Collection
    {
        return $this->activeTrainers()
            ->with('user:id,name')
            ->orderByDesc('experience_years')
            ->orderBy('id')
            ->limit(self::TRAINER_LIMIT)
            ->get();
    }

    public function trainerCount(): int
    {
        return $this->activeTrainers()->count();
    }

    /** Các buổi gần nhất còn lên lịch của bộ môn đang áp dụng. */
    public function upcomingSessions(): Collection
    {
        return ClassSession::query()
            ->with(['gymClass', 'trainer.user:id,name'])
            ->withCount(['bookings as booked_count' => fn (Builder $query) => $query->where('status', BookingStatus::Booked)])
            ->where('status', ClassSessionStatus::Scheduled)
            ->where('starts_at', '>', now())
            ->whereHas('gymClass', fn (Builder $query) => $query->where('status', CatalogStatus::Active))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(self::SESSION_LIMIT)
            ->get();
    }

    private function activeTrainers(): Builder
    {
        return Trainer::query()->whereHas('user', fn (Builder $query) => $query->where('status', AccountStatus::Active));
    }
}
