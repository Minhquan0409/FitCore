<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\TrainerAttendanceStatus;
use App\Http\Controllers\Controller;
use App\Models\Payroll;
use App\Models\Trainer;
use App\Services\TrainerAttendanceService;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Bảng chấm công là đầu vào của bảng lương nên dùng chung quyền quản lý lương. */
class TrainerAttendanceController extends Controller
{
    public function __construct(private TrainerAttendanceService $attendances) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('manage', Payroll::class);

        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']], attributes: ['month' => 'tháng']);

        return $this->grid(Carbon::createFromFormat('!Y-m', $data['month'] ?? now()->format('Y-m')));
    }

    public function save(Request $request, Trainer $trainer): JsonResponse
    {
        Gate::authorize('manage', Payroll::class);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::enum(TrainerAttendanceStatus::class)],
            'check_in' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:255'],
        ], attributes: ['date' => 'ngày', 'status' => 'trạng thái', 'check_in' => 'giờ vào', 'note' => 'ghi chú']);

        $date = Carbon::createFromFormat('!Y-m-d', $data['date']);
        $this->attendances->save($trainer, $date, [
            'status' => $data['status'] ?? null,
            'check_in' => $data['check_in'] ?? null,
            'note' => $data['note'] ?? null,
        ], $request->user());

        return $this->grid($date->startOfMonth());
    }

    public function markDay(Request $request): JsonResponse
    {
        Gate::authorize('manage', Payroll::class);

        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']], attributes: ['date' => 'ngày']);
        $date = Carbon::createFromFormat('!Y-m-d', $data['date']);
        $this->attendances->markDayPresent($date, $request->user());

        return $this->grid($date->startOfMonth());
    }

    private function grid(CarbonInterface $month): JsonResponse
    {
        return response()->json(['data' => $this->attendances->grid($month)]);
    }
}
