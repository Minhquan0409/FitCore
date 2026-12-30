<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\PtScheduleStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PtScheduleResource;
use App\Models\PtSchedule;
use App\Services\PtScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Admin duyệt yêu cầu lịch PT cố định; middleware role:admin chặn vai trò khác. */
class PtScheduleController extends Controller
{
    private const RELATIONS = ['member.user', 'trainer.user'];

    public function __construct(private PtScheduleService $schedules) {}

    /** Yêu cầu đang chờ, gửi trước đứng trước. */
    public function index(): AnonymousResourceCollection
    {
        return PtScheduleResource::collection(PtSchedule::query()
            ->with(self::RELATIONS)
            ->where('status', PtScheduleStatus::Pending)
            ->orderBy('id')
            ->paginate(10));
    }

    public function preview(Request $request, PtSchedule $schedule): JsonResponse
    {
        return response()->json(['data' => $this->schedules->preview($schedule, $request->user())]);
    }

    public function approve(Request $request, PtSchedule $schedule): JsonResponse
    {
        return response()->json(['data' => $this->schedules->approve($schedule, $request->user())]);
    }

    public function reject(Request $request, PtSchedule $schedule): PtScheduleResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], attributes: ['reason' => 'lý do từ chối']);

        return new PtScheduleResource($this->schedules->decline($schedule, $data['reason'], $request->user())->load(self::RELATIONS));
    }
}
