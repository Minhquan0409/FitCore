<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\PlanStatus;
use App\Models\Member;
use App\Models\PtSessionRecord;
use App\Models\Trainer;
use Illuminate\Database\Eloquent\Builder;

/** Số liệu của huấn luyện viên, tính bằng truy vấn tổng hợp trên hội viên đang được phân công. */
class TrainerDashboardService
{
    private const MONTHS = 6;

    private const ATTENTION_LIMIT = 5;

    /** Quá số ngày này không có số đo mới thì coi là cần cập nhật tiến độ. */
    public const STALE_PROGRESS_DAYS = 30;

    public function summary(Trainer $trainer): array
    {
        $assigned = fn () => $this->assigned($trainer);
        $withoutActive = fn (string $relation) => fn () => $assigned()->whereDoesntHave($relation, fn ($query) => $query->where('status', PlanStatus::Active));

        return [
            'members' => $assigned()->count(),
            'without_workout_plan' => $withoutActive('workoutPlans')()->count(),
            'without_nutrition_plan' => $withoutActive('nutritionPlans')()->count(),
            'stale_progress' => $this->staleProgress($assigned())->count(),
            'stale_progress_days' => self::STALE_PROGRESS_DAYS,
            'pt_sessions_this_month' => $this->ptSessions($trainer)->where('performed_at', '>=', today()->startOfMonth())->count(),
            'pt_sessions_by_month' => $this->ptSessionsByMonth($trainer),
            'attention' => $this->attention($assigned()),
        ];
    }

    /** Hội viên đang được phân công và còn hoạt động. */
    private function assigned(Trainer $trainer): Builder
    {
        return Member::query()
            ->whereHas('currentAssignment', fn ($query) => $query->where('trainer_id', $trainer->id))
            ->whereHas('user', fn ($query) => $query->where('status', AccountStatus::Active));
    }

    private function staleProgress(Builder $members): Builder
    {
        return $members->whereDoesntHave('progressRecords', fn ($query) => $query
            ->where('recorded_on', '>=', today()->subDays(self::STALE_PROGRESS_DAYS)->toDateString()));
    }

    /** Hội viên thiếu kế hoạch tập hoặc lâu chưa đo; mỗi người kèm lý do để giao diện nêu rõ. */
    private function attention(Builder $members): array
    {
        $since = today()->subDays(self::STALE_PROGRESS_DAYS)->toDateString();

        return $members
            ->with('user')
            ->withExists([
                'workoutPlans as has_workout_plan' => fn ($query) => $query->where('status', PlanStatus::Active),
                'progressRecords as has_recent_progress' => fn ($query) => $query->where('recorded_on', '>=', $since),
            ])
            ->where(fn ($query) => $query
                ->whereDoesntHave('workoutPlans', fn ($query) => $query->where('status', PlanStatus::Active))
                ->orWhereDoesntHave('progressRecords', fn ($query) => $query->where('recorded_on', '>=', $since)))
            ->orderBy('member_code')
            ->limit(self::ATTENTION_LIMIT)
            ->get()
            ->map(fn (Member $member) => [
                'id' => $member->id,
                'member_code' => $member->member_code,
                'name' => $member->user->name,
                'reasons' => array_values(array_filter([
                    $member->has_workout_plan ? null : 'Chưa có kế hoạch tập đang áp dụng',
                    $member->has_recent_progress ? null : 'Chưa đo tiến độ trong '.self::STALE_PROGRESS_DAYS.' ngày',
                ])),
            ])
            ->all();
    }

    private function ptSessions(Trainer $trainer): Builder
    {
        return PtSessionRecord::query()->where('trainer_id', $trainer->id)->whereNull('voided_at')->attended();
    }

    /** Buổi PT đã ghi theo tháng, gồm cả tháng không có buổi nào. */
    private function ptSessionsByMonth(Trainer $trainer): array
    {
        $from = today()->startOfMonth()->subMonths(self::MONTHS - 1);

        $counts = $this->ptSessions($trainer)
            ->where('performed_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(performed_at, '%Y-%m') AS month, COUNT(*) AS total")
            ->groupBy('month')
            ->pluck('total', 'month');

        return collect(range(0, self::MONTHS - 1))
            ->map(fn (int $offset) => $from->copy()->addMonths($offset)->format('Y-m'))
            ->map(fn (string $month) => ['month' => $month, 'count' => (int) ($counts[$month] ?? 0)])
            ->all();
    }
}
