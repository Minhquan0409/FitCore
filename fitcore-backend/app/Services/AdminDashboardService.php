<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\AttendanceState;
use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\PaymentStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Services\Reports\DateRange;
use App\Services\Reports\MemberReport;
use App\Services\Reports\RevenueReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Số liệu tổng quan, tính trực tiếp từ database bằng truy vấn tổng hợp.
 */
class AdminDashboardService
{
    private const GROWTH_MONTHS = 6;

    private const TOP_TRAINERS = 5;

    public function __construct(private RevenueReport $revenue, private MemberReport $members) {}

    public function summary(): array
    {
        $activeUser = fn (Builder $query) => $query->where('status', AccountStatus::Active);

        $members = Member::count();
        $activeMembers = Member::whereHas('user', $activeUser)->count();

        return [
            'members' => [
                'total' => $members,
                'active' => $activeMembers,
                'inactive' => $members - $activeMembers,
                'new_this_month' => Member::where('joined_at', '>=', today()->startOfMonth()->toDateString())->count(),
                'without_trainer' => Member::whereHas('user', $activeUser)->whereDoesntHave('currentAssignment')->count(),
            ],
            'trainers' => [
                'total' => Trainer::count(),
                'active' => Trainer::whereHas('user', $activeUser)->count(),
            ],
            'plans' => [
                'total' => MembershipPlan::count(),
                'active' => MembershipPlan::where('status', CatalogStatus::Active)->count(),
            ],
            'revenue' => $this->revenue(),
            'attendance' => [
                'today' => Attendance::where('checked_in_at', '>=', today())->count(),
                'inside' => Attendance::query()->inState(AttendanceState::Inside)->count(),
            ],
            'subscriptions' => [
                'active' => Subscription::query()->activeOn()->count(),
                'expiring' => $this->members->expiringSummary(),
                'pending_payments' => Payment::where('status', PaymentStatus::Pending)->count(),
            ],
            'classes' => [
                'sessions_today' => ClassSession::query()->where('status', ClassSessionStatus::Scheduled)
                    ->whereBetween('starts_at', [today(), today()->endOfDay()])->count(),
            ],
            'member_growth' => $this->memberGrowth(),
            'trainer_load' => $this->trainerLoad($activeUser),
        ];
    }

    /** Doanh thu (chỉ giao dịch đã thu) tháng này, tháng trước và 6 tháng gần nhất. */
    private function revenue(): array
    {
        $today = CarbonImmutable::today();
        $thisMonth = $today->startOfMonth();
        $lastMonth = $thisMonth->subMonth();

        return [
            'this_month' => $this->revenue->total(new DateRange($thisMonth, $today)),
            'last_month' => $this->revenue->total(new DateRange($lastMonth, $lastMonth->endOfMonth())),
            'series' => $this->revenue->series(new DateRange($thisMonth->subMonths(self::GROWTH_MONTHS - 1), $today), DateRange::GROUP_MONTH),
        ];
    }

    /** Hội viên mới theo tháng tham gia, gồm cả tháng không có ai. */
    private function memberGrowth(): array
    {
        $from = today()->startOfMonth()->subMonths(self::GROWTH_MONTHS - 1);

        $counts = Member::query()
            ->where('joined_at', '>=', $from->toDateString())
            ->selectRaw("DATE_FORMAT(joined_at, '%Y-%m') AS month, COUNT(*) AS total")
            ->groupBy('month')
            ->pluck('total', 'month');

        return collect(range(0, self::GROWTH_MONTHS - 1))
            ->map(function (int $offset) use ($from, $counts) {
                $month = $from->copy()->addMonths($offset)->format('Y-m');

                return ['month' => $month, 'count' => (int) ($counts[$month] ?? 0)];
            })
            ->all();
    }

    private function trainerLoad(\Closure $activeUser): array
    {
        return Trainer::query()
            ->whereHas('user', $activeUser)
            ->with('user:id,name')
            ->withCount('currentAssignments')
            ->orderByDesc('current_assignments_count')
            ->orderBy('id')
            ->limit(self::TOP_TRAINERS)
            ->get()
            ->map(fn (Trainer $trainer) => [
                'id' => $trainer->id,
                'name' => $trainer->user->name,
                'trainer_code' => $trainer->trainer_code,
                'members' => $trainer->current_assignments_count,
            ])
            ->all();
    }
}
