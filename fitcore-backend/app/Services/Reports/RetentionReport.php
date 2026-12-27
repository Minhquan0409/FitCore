<?php

namespace App\Services\Reports;

use App\Enums\AccountStatus;
use App\Enums\PlanCategory;
use App\Enums\RetentionRisk;
use App\Enums\SubscriptionStatus;
use App\Models\Member;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Giữ chân hội viên: tỷ lệ gia hạn theo ngày hết hạn, và danh sách hội viên có nguy cơ nghỉ tập tính tại hôm nay.
 */
class RetentionReport
{
    /** Gói PT là số dư buổi tập, không nối tiếp theo thời gian nên không tính gia hạn. */
    private const CATEGORIES = [PlanCategory::Gym, PlanCategory::Combo, PlanCategory::GymClass];

    private const PER_PAGE = 10;

    /**
     * Gói đến hạn là gói đã hết thời gian chờ gia hạn. Đã gia hạn khi hội viên có gói cùng nhóm
     * (Gym và Combo chung; mỗi bộ môn một nhóm) kết thúc muộn hơn và bắt đầu trong thời gian chờ.
     */
    public function build(DateRange $range): array
    {
        $grace = (int) config('gym.renewal_grace_days');
        $closedBefore = today()->subDays($grace)->toDateString();

        $rows = $this->ended($range)
            ->where('s.end_date', '<', $closedBefore)
            ->selectRaw(DateRange::sqlBucket('s.end_date', DateRange::GROUP_MONTH)." AS bucket, s.category AS category, COUNT(*) AS due, SUM(EXISTS (
                SELECT 1 FROM subscriptions n
                WHERE n.member_id = s.member_id AND n.status IN ('active', 'suspended')
                  AND n.end_date > s.end_date AND n.start_date <= DATE_ADD(s.end_date, INTERVAL ? DAY)
                  AND ((s.category <> 'class' AND n.category IN ('gym', 'combo'))
                    OR (s.category = 'class' AND n.category = 'class' AND n.gym_class_id = s.gym_class_id))
            )) AS renewed", [$grace])
            ->groupBy('bucket', 'category')
            ->get();

        $byMonth = $rows->groupBy('bucket');
        $byCategory = $rows->groupBy('category');

        return [
            'grace_days' => $grace,
            ...$this->summary($rows),
            'pending' => $this->ended($range)->where('s.end_date', '>=', $closedBefore)->count(),
            'series' => array_map(
                fn (string $bucket) => ['bucket' => $bucket, ...$this->summary($byMonth->get($bucket, collect()))],
                $range->buckets(DateRange::GROUP_MONTH),
            ),
            'by_category' => array_map(fn (PlanCategory $category) => [
                'category' => ['value' => $category->value, 'label' => $category->label(), 'color' => $category->color()],
                ...$this->summary($byCategory->get($category->value, collect())),
            ], self::CATEGORIES),
        ];
    }

    /**
     * Hội viên đang hoạt động, không tạm ngưng gói, rơi vào ít nhất một lý do (hoặc đúng lý do được lọc).
     * Người lâu không đến nhất xếp trước.
     */
    public function atRisk(?RetentionRisk $reason): LengthAwarePaginator
    {
        $reasons = $reason ? [$reason] : RetentionRisk::cases();

        $members = $this->watched()
            ->where(function (Builder $query) use ($reasons) {
                foreach ($reasons as $risk) {
                    $query->orWhere(fn (Builder $query) => $this->matching($query, $risk));
                }
            })
            ->with(['user', 'currentAssignment.trainer.user'])
            ->withMax(['subscriptions as coverage_end' => fn (Builder $query) => $this->usable($query)], 'end_date')
            ->withMax(['subscriptions as last_end' => fn (Builder $query) => $query->where('status', SubscriptionStatus::Active)], 'end_date')
            ->withMax('attendances as last_visit', 'checked_in_at')
            ->orderBy('last_visit')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Mỗi lý do một truy vấn trên các hội viên của trang, dùng đúng điều kiện đã lọc ở trên.
        $ids = $members->getCollection()->modelKeys();
        $matched = collect(RetentionRisk::cases())->mapWithKeys(fn (RetentionRisk $risk) => [
            $risk->value => $this->watched()->whereKey($ids)->where(fn (Builder $query) => $this->matching($query, $risk))->pluck('id')->flip(),
        ]);

        return $members->through(fn (Member $member) => [
            'id' => $member->id,
            'member_code' => $member->member_code,
            'name' => $member->user->name,
            'phone' => $member->user->phone,
            'trainer' => $member->currentAssignment?->trainer->user->name,
            'last_visit' => $member->last_visit ? Carbon::parse($member->last_visit)->toIso8601String() : null,
            'end_date' => substr((string) ($member->coverage_end ?? $member->last_end), 0, 10) ?: null,
            'reasons' => collect(RetentionRisk::cases())
                ->filter(fn (RetentionRisk $risk) => $matched[$risk->value]->has($member->id))
                ->map(fn (RetentionRisk $risk) => ['value' => $risk->value, 'label' => $risk->label(), 'color' => $risk->color()])
                ->values()->all(),
        ]);
    }

    /** Gói đã kích hoạt, không tính PT, có ngày hết hạn trong khoảng và đã qua. */
    private function ended(DateRange $range): QueryBuilder
    {
        return DB::table('subscriptions as s')
            ->where('s.status', SubscriptionStatus::Active->value)
            ->where('s.category', '!=', PlanCategory::Pt->value)
            ->whereBetween('s.end_date', [$range->from->toDateString(), $range->to->toDateString()])
            ->where('s.end_date', '<', today()->toDateString());
    }

    /** @return array{due: int, renewed: int, rate: ?float} */
    private function summary(Collection $rows): array
    {
        $due = (int) $rows->sum('due');
        $renewed = (int) $rows->sum('renewed');

        return ['due' => $due, 'renewed' => $renewed, 'rate' => $due > 0 ? round($renewed / $due * 100, 1) : null];
    }

    /** Tài khoản đang hoạt động và không có gói tạm ngưng (đã chủ động xin nghỉ). */
    private function watched(): Builder
    {
        return Member::query()
            ->whereHas('user', fn (Builder $query) => $query->where('status', AccountStatus::Active))
            ->whereDoesntHave('subscriptions', fn (Builder $query) => $query->where('status', SubscriptionStatus::Suspended));
    }

    /** Gói còn dùng được, kể cả gói chưa bắt đầu; gói PT đã hết buổi thì không tính. */
    private function usable(Builder $query): Builder
    {
        return $query->where('status', SubscriptionStatus::Active)
            ->where('end_date', '>=', today()->toDateString())
            ->where(fn (Builder $query) => $query
                ->where('category', '!=', PlanCategory::Pt)
                ->orWhere(fn (Builder $query) => $query->withPtBalance()));
    }

    private function matching(Builder $query, RetentionRisk $risk): void
    {
        $today = today()->toDateString();

        match ($risk) {
            // Đang được vào tập nhưng đã đủ số ngày không check-in; chưa đến lần nào thì tính từ ngày bắt đầu gói.
            RetentionRisk::Inactive => $query
                ->whereHas('subscriptions', fn (Builder $query) => $query->grantsEntry())
                ->whereDoesntHave('attendances', fn (Builder $query) => $query
                    ->where('checked_in_at', '>=', today()->subDays((int) config('gym.inactive_days') - 1)))
                ->where(fn (Builder $query) => $query
                    ->whereHas('attendances')
                    ->orWhereHas('subscriptions', fn (Builder $query) => $query->grantsEntry()
                        ->where('start_date', '<=', today()->subDays((int) config('gym.inactive_days'))->toDateString()))),
            // Gói còn dùng được muộn nhất hết hạn trong vài ngày tới.
            RetentionRisk::Expiring => $query
                ->whereHas('subscriptions', fn (Builder $query) => $this->usable($query))
                ->whereDoesntHave('subscriptions', fn (Builder $query) => $this->usable($query)
                    ->where('end_date', '>', today()->addDays(MemberReport::EXPIRING_DAYS)->toDateString())),
            // Gói cuối cùng vừa hết hạn, còn trong thời gian chờ gia hạn.
            RetentionRisk::Lapsed => $query
                ->whereDoesntHave('subscriptions', fn (Builder $query) => $query
                    ->where('status', SubscriptionStatus::Active)->where('end_date', '>=', $today))
                ->whereHas('subscriptions', fn (Builder $query) => $query
                    ->where('status', SubscriptionStatus::Active)
                    ->where('end_date', '>=', today()->subDays((int) config('gym.renewal_grace_days'))->toDateString())),
        };
    }
}
