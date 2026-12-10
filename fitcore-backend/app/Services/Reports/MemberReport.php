<?php

namespace App\Services\Reports;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Enums\PlanCategory;
use App\Models\Member;
use App\Models\Subscription;

/** Thống kê hội viên: quy mô, tăng trưởng theo ngày tham gia, giới tính và tình trạng gói đang dùng. */
class MemberReport
{
    private const EXPIRING_DAYS = 7;

    public function build(DateRange $range): array
    {
        $activeUser = fn ($query) => $query->where('status', AccountStatus::Active);
        $total = Member::count();
        $active = Member::whereHas('user', $activeUser)->count();

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => $total - $active,
            'new_in_range' => Member::whereBetween('joined_at', [$range->from->toDateString(), $range->to->toDateString()])->count(),
            'with_active_plan' => Member::whereHas('user', $activeUser)->whereHas('subscriptions', fn ($query) => $query->activeOn())->count(),
            'without_active_plan' => Member::whereHas('user', $activeUser)->whereDoesntHave('subscriptions', fn ($query) => $query->activeOn())->count(),
            'expiring_subscriptions' => $this->expiringSummary(),
            'growth' => $this->growth($range),
            'by_gender' => $this->byGender(),
            'plans_by_category' => $this->plansByCategory(),
        ];
    }

    /** @return array{days: int, count: int} */
    public function expiringSummary(): array
    {
        return ['days' => self::EXPIRING_DAYS, 'count' => $this->expiring()];
    }

    /** Gói đang hiệu lực sẽ hết hạn trong vài ngày tới (từ hôm nay). */
    public function expiring(): int
    {
        return Subscription::query()->activeOn()
            ->whereDate('end_date', '<=', today()->addDays(self::EXPIRING_DAYS)->toDateString())->count();
    }

    /** Hội viên mới theo tháng tham gia và tổng số hội viên lũy kế cuối mỗi tháng. */
    private function growth(DateRange $range): array
    {
        $first = $range->from->startOfMonth();
        $new = Member::query()
            ->whereBetween('joined_at', [$first->toDateString(), $range->to->toDateString()])
            ->selectRaw("DATE_FORMAT(joined_at, '%Y-%m') AS bucket, COUNT(*) AS total")->groupBy('bucket')->pluck('total', 'bucket');
        $running = Member::where('joined_at', '<', $first->toDateString())->count();

        return array_map(function (array $row) use (&$running) {
            $running += $row['new'];

            return ['bucket' => $row['bucket'], 'new' => $row['new'], 'total' => $running];
        }, (new DateRange($first, $range->to))->fill(DateRange::GROUP_MONTH, $new, 'new'));
    }

    private function byGender(): array
    {
        $counts = Member::query()->selectRaw('gender, COUNT(*) AS total')->groupBy('gender')->pluck('total', 'gender');

        $rows = collect(Gender::cases())->map(fn (Gender $gender) => [
            'gender' => ['value' => $gender->value, 'label' => $gender->label(), 'color' => $gender->color()],
            'count' => (int) ($counts[$gender->value] ?? 0),
        ]);

        // Hội viên chưa khai báo giới tính.
        return $rows->push([
            'gender' => ['value' => 'unknown', 'label' => 'Chưa khai báo', 'color' => 'secondary'],
            'count' => (int) ($counts[''] ?? 0),
        ])->all();
    }

    /** Số gói đang hiệu lực theo loại. */
    private function plansByCategory(): array
    {
        $counts = Subscription::query()->activeOn()->selectRaw('category, COUNT(*) AS total')->groupBy('category')->pluck('total', 'category');

        return collect(PlanCategory::cases())->map(fn (PlanCategory $category) => [
            'category' => ['value' => $category->value, 'label' => $category->label(), 'color' => $category->color()],
            'count' => (int) ($counts[$category->value] ?? 0),
        ])->all();
    }
}
