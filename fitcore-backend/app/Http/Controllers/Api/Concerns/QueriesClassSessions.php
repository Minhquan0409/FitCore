<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Enums\BookingStatus;
use App\Models\ClassSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Truy vấn lịch buổi học dùng chung cho Admin, huấn luyện viên và hội viên. */
trait QueriesClassSessions
{
    /** Buổi học kèm bộ môn, huấn luyện viên và số chỗ đã đặt (không gây N+1). */
    private function sessionQuery(): Builder
    {
        return ClassSession::query()
            ->with(['gymClass', 'trainer.user'])
            ->withCount(['bookings as booked_count' => fn ($query) => $query->where('status', BookingStatus::Booked)]);
    }

    private function rangeRules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /** Lọc theo ngày (gồm cả ngày cuối), theo múi giờ ứng dụng. */
    private function inRange(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('starts_at', '>=', Carbon::createFromFormat('Y-m-d', $from)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('starts_at', '<', Carbon::createFromFormat('Y-m-d', $to)->startOfDay()->addDay()));
    }
}
