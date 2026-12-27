<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\RetentionRisk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRangeRequest;
use App\Http\Requests\Admin\RetentionRangeRequest;
use App\Services\Reports\AttendanceReport;
use App\Services\Reports\ClassReport;
use App\Services\Reports\MemberReport;
use App\Services\Reports\RetentionReport;
use App\Services\Reports\RevenueReport;
use App\Services\Reports\TrainerReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Báo cáo tổng hợp từ dữ liệu thật; chỉ Admin (middleware vai trò và Gate view-reports). */
class ReportController extends Controller
{
    public function revenue(ReportRangeRequest $request, RevenueReport $report): JsonResponse
    {
        return $this->respond($request, $report->build($request->range(), $request->group()));
    }

    public function members(ReportRangeRequest $request, MemberReport $report): JsonResponse
    {
        return $this->respond($request, $report->build($request->range()));
    }

    public function attendance(ReportRangeRequest $request, AttendanceReport $report): JsonResponse
    {
        return $this->respond($request, $report->build($request->range(), $request->group()));
    }

    public function trainers(ReportRangeRequest $request, TrainerReport $report): JsonResponse
    {
        return $this->respond($request, ['trainers' => $report->build($request->range())]);
    }

    public function classes(ReportRangeRequest $request, ClassReport $report): JsonResponse
    {
        return $this->respond($request, $report->build($request->range()));
    }

    public function retention(RetentionRangeRequest $request, RetentionReport $report): JsonResponse
    {
        return $this->respond($request, $report->build($request->range()));
    }

    /** Tính tại hôm nay nên không nhận khoảng ngày. */
    public function atRisk(Request $request, RetentionReport $report): AnonymousResourceCollection
    {
        Gate::authorize('view-reports');

        $filters = $request->validate(['reason' => ['nullable', Rule::enum(RetentionRisk::class)]], attributes: ['reason' => 'lý do']);

        return JsonResource::collection($report->atRisk(RetentionRisk::tryFrom($filters['reason'] ?? '')))->additional([
            'reasons' => array_map(fn (RetentionRisk $risk) => ['value' => $risk->value, 'label' => $risk->label()], RetentionRisk::cases()),
            'thresholds' => ['inactive_days' => (int) config('gym.inactive_days'), 'expiring_days' => MemberReport::EXPIRING_DAYS, 'grace_days' => (int) config('gym.renewal_grace_days')],
        ]);
    }

    private function respond(ReportRangeRequest $request, array $data): JsonResponse
    {
        $range = $request->range();

        return response()->json([
            'range' => ['from' => $range->from->toDateString(), 'to' => $range->to->toDateString()],
            'data' => $data,
        ]);
    }
}
