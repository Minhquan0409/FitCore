<?php

namespace App\Services\Reports;

use App\Enums\PaymentStatus;
use App\Enums\PlanCategory;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * Doanh thu chỉ tính giao dịch `paid` theo ngày thu tiền (`paid_at`). Giao dịch đã hoàn tiền không
 * nằm trong doanh thu và được báo riêng; giao dịch chờ, thất bại, đã hủy không được tính.
 */
class RevenueReport
{
    private const TOP_PLANS = 5;

    public function build(DateRange $range, string $group): array
    {
        $paid = fn () => Payment::query()->where('status', PaymentStatus::Paid)->whereBetween('paid_at', [$range->from, $range->to]);
        $totals = $paid()->selectRaw('COALESCE(SUM(amount), 0) AS revenue, COUNT(*) AS payments')->first();
        $refunded = Payment::query()->where('status', PaymentStatus::Refunded)->whereBetween('paid_at', [$range->from, $range->to])
            ->selectRaw('COALESCE(SUM(amount), 0) AS amount, COUNT(*) AS payments')->first();

        return [
            'group' => $group,
            'total' => $this->money($totals->revenue),
            'payments' => (int) $totals->payments,
            'average' => $totals->payments > 0 ? $this->money($totals->revenue / $totals->payments) : '0.00',
            'refunded' => ['total' => $this->money($refunded->amount), 'payments' => (int) $refunded->payments],
            'series' => $this->series($range, $group),
            'by_method' => $this->byMethod($paid()),
            'by_category' => $this->byCategory($range),
            'top_plans' => $this->topPlans($range),
        ];
    }

    /** Tổng doanh thu trong khoảng, cho Dashboard. */
    public function total(DateRange $range): string
    {
        return $this->money(Payment::query()
            ->where('status', PaymentStatus::Paid)->whereBetween('paid_at', [$range->from, $range->to])->sum('amount'));
    }

    /** @return list<array{bucket: string, amount: string}> */
    public function series(DateRange $range, string $group): array
    {
        $bucket = DateRange::sqlBucket('paid_at', $group);
        $amounts = Payment::query()
            ->where('status', PaymentStatus::Paid)->whereBetween('paid_at', [$range->from, $range->to])
            ->selectRaw("{$bucket} AS bucket, SUM(amount) AS amount")->groupBy('bucket')->pluck('amount', 'bucket');

        return array_map(
            fn (array $row) => ['bucket' => $row['bucket'], 'amount' => $this->money($row['amount'])],
            $range->fill($group, $amounts, 'amount'),
        );
    }

    private function byMethod($paid): array
    {
        return $paid->selectRaw('method, SUM(amount) AS amount, COUNT(*) AS payments')->groupBy('method')->orderByDesc('amount')->get()
            ->map(fn ($row) => [
                'method' => $this->option($row->method, $row->method->value),
                'amount' => $this->money($row->amount),
                'payments' => (int) $row->payments,
            ])->all();
    }

    private function byCategory(DateRange $range): array
    {
        return $this->joinedPaid($range)
            ->selectRaw('subscriptions.category AS category, SUM(payments.amount) AS amount, COUNT(*) AS payments')
            ->groupBy('subscriptions.category')->orderByDesc('amount')->get()
            ->map(fn ($row) => [
                'category' => $this->option(PlanCategory::tryFrom($row->category), $row->category),
                'amount' => $this->money($row->amount),
                'payments' => (int) $row->payments,
            ])->all();
    }

    private function topPlans(DateRange $range): array
    {
        return $this->joinedPaid($range)
            ->selectRaw('subscriptions.plan_name AS plan, SUM(payments.amount) AS amount, COUNT(*) AS payments')
            ->groupBy('subscriptions.plan_name')->orderByDesc('amount')->limit(self::TOP_PLANS)->get()
            ->map(fn ($row) => ['plan' => $row->plan, 'amount' => $this->money($row->amount), 'payments' => (int) $row->payments])->all();
    }

    private function joinedPaid(DateRange $range)
    {
        return DB::table('payments')
            ->join('subscriptions', 'subscriptions.id', '=', 'payments.subscription_id')
            ->where('payments.status', PaymentStatus::Paid->value)
            ->whereBetween('payments.paid_at', [$range->from, $range->to]);
    }

    /** Số tiền dạng chuỗi hai chữ số thập phân, như cột DECIMAL(12,2), để không mất chính xác khi qua JSON. */
    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function option($case, string $fallback): array
    {
        return $case ? ['value' => $case->value, 'label' => $case->label(), 'color' => $case->color()] : ['value' => $fallback, 'label' => $fallback, 'color' => 'secondary'];
    }
}
