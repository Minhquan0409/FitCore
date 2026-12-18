<?php

namespace App\Services\Ai\Tools;

use App\Models\Member;
use App\Services\Ai\ChatTool;
use App\Services\MemberDashboardService;

/** Tổng quan của hội viên: dùng lại đúng số liệu của Dashboard Member. */
class GetOverview extends ChatTool
{
    public function __construct(private MemberDashboardService $dashboard) {}

    public function name(): string
    {
        return 'get_overview';
    }

    public function description(): string
    {
        return 'Tổng quan của hội viên đang trò chuyện: các gói tập còn hiệu lực (số ngày còn lại, số buổi PT còn lại), '
            .'đơn chờ thanh toán, gói tạm ngưng, số buổi tập mỗi tháng trong 6 tháng gần đây, lần check-in gần nhất, '
            .'tiến độ kế hoạch tập, tổng calo thực đơn đang áp dụng và cân nặng gần nhất.';
    }

    public function parameters(): array
    {
        return $this->schema();
    }

    public function run(Member $member, array $input): array
    {
        $summary = $this->dashboard->summary($member);

        $summary['subscriptions'] = array_map(fn (array $subscription) => [
            'plan_name' => $subscription['plan_name'],
            'category' => $subscription['category']['label'],
            'end_date' => $subscription['end_date'],
            'days_left' => $subscription['days_left'],
            'pt_remaining' => $subscription['pt_remaining'],
        ], $summary['subscriptions']);

        return $summary;
    }
}
