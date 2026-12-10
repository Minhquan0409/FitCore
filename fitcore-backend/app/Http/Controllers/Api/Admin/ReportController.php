<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRangeRequest;
use App\Services\Reports\AttendanceReport;
use App\Services\Reports\ClassReport;
use App\Services\Reports\MemberReport;
use App\Services\Reports\RevenueReport;
use App\Services\Reports\TrainerReport;
use Illuminate\Http\JsonResponse;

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

    private function respond(ReportRangeRequest $request, array $data): JsonResponse
    {
        $range = $request->range();

        return response()->json([
            'range' => ['from' => $range->from->toDateString(), 'to' => $range->to->toDateString()],
            'data' => $data,
        ]);
    }
}
