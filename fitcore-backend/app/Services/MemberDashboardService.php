<?php

namespace App\Services;

use App\Enums\PlanStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Member;
use App\Models\Subscription;

/** Số liệu tổng quan của một hội viên, tính trực tiếp từ database. */
class MemberDashboardService
{
    private const MONTHS = 6;

    public function summary(Member $member): array
    {
        return [
            'trainer_name' => $member->currentAssignment()->first()?->trainer->user->name,
            'subscriptions' => $this->subscriptions($member),
            'has_pending_order' => $member->subscriptions()->where('status', SubscriptionStatus::Pending)->exists(),
            'has_suspended' => $member->subscriptions()->where('status', SubscriptionStatus::Suspended)->exists(),
            'attendance' => $this->attendance($member),
            'workout' => $this->workout($member),
            'nutrition' => $this->nutrition($member),
            'progress' => $this->progress($member),
        ];
    }

    /** Gói đang hiệu lực, gói sắp hết hạn nhất trước. */
    private function subscriptions(Member $member): array
    {
        return $member->subscriptions()->activeOn()->withPtUsage()->orderBy('end_date')->orderBy('id')->get()
            ->map(fn (Subscription $subscription) => [
                'id' => $subscription->id,
                'plan_name' => $subscription->plan_name,
                'category' => ['value' => $subscription->category->value, 'label' => $subscription->category->label(), 'color' => $subscription->category->color()],
                'end_date' => $subscription->end_date->toDateString(),
                'days_left' => (int) today()->diffInDays($subscription->end_date),
                'pt_remaining' => $subscription->pt_sessions === null ? null : $subscription->pt_sessions - $subscription->ptUsed(),
            ])
            ->all();
    }

    private function attendance(Member $member): array
    {
        $from = today()->startOfMonth()->subMonths(self::MONTHS - 1);

        $counts = $member->attendances()
            ->where('checked_in_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(checked_in_at, '%Y-%m') AS month, COUNT(*) AS total")
            ->groupBy('month')
            ->pluck('total', 'month');

        $months = collect(range(0, self::MONTHS - 1))
            ->map(fn (int $offset) => $from->copy()->addMonths($offset)->format('Y-m'))
            ->map(fn (string $month) => ['month' => $month, 'count' => (int) ($counts[$month] ?? 0)]);

        return [
            'this_month' => $months->last()['count'],
            'last_check_in' => $member->attendances()->latest('checked_in_at')->first()?->checked_in_at->toIso8601String(),
            'by_month' => $months->all(),
        ];
    }

    private function workout(Member $member): ?array
    {
        $plan = $member->workoutPlans()->where('status', PlanStatus::Active)->withCount([
            'items as total',
            'items as completed' => fn ($query) => $query->whereNotNull('completed_at'),
        ])->first();

        return $plan ? ['id' => $plan->id, 'title' => $plan->title, 'total' => $plan->total, 'completed' => $plan->completed] : null;
    }

    private function nutrition(Member $member): ?array
    {
        $plan = $member->nutritionPlans()->where('status', PlanStatus::Active)->withSum('meals as calories', 'calories')->first();

        return $plan ? ['id' => $plan->id, 'title' => $plan->title, 'calories' => (int) $plan->calories] : null;
    }

    private function progress(Member $member): array
    {
        $weighed = fn () => $member->progressRecords()->whereNotNull('weight_kg');
        $first = $weighed()->oldest('recorded_on')->oldest('id')->value('weight_kg');
        $latest = $weighed()->latest('recorded_on')->latest('id')->value('weight_kg');

        return [
            'count' => $member->progressRecords()->count(),
            'last_recorded_on' => $member->progressRecords()->max('recorded_on'),
            'latest_weight_kg' => $latest === null ? null : (float) $latest,
            'weight_change_kg' => $first === null ? null : round((float) $latest - (float) $first, 2),
        ];
    }
}
