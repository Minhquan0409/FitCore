<?php

namespace App\Http\Controllers\Api;

use App\Enums\PtScheduleStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\PtScheduleRequest;
use App\Http\Resources\PtScheduleResource;
use App\Models\PtSchedule;
use App\Services\PtScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Lịch PT cố định của chính hội viên; không nhận ID hội viên hay huấn luyện viên từ trình duyệt. */
class MyPtScheduleController extends Controller
{
    private const RELATIONS = ['member.user', 'trainer.user'];

    public function __construct(private PtScheduleService $schedules) {}

    public function show(Request $request): JsonResponse
    {
        $member = $request->user()->member;
        abort_if($member === null, 404);

        $latest = fn (PtScheduleStatus $status) => $member->ptSchedules()->with(self::RELATIONS)->where('status', $status)->latest('id')->first();
        $resource = fn (?PtSchedule $schedule) => $schedule ? new PtScheduleResource($schedule) : null;
        // Chỉ nhắc yêu cầu bị từ chối khi đó là yêu cầu mới nhất.
        $last = $member->ptSchedules()->with(self::RELATIONS)->latest('id')->first();

        return response()->json(['data' => [
            'trainer_name' => $member->currentAssignment()->with('trainer.user')->first()?->trainer->user->name,
            'current' => $resource($latest(PtScheduleStatus::Approved)),
            'pending' => $resource($latest(PtScheduleStatus::Pending)),
            'rejected' => $resource($last?->status === PtScheduleStatus::Rejected ? $last : null),
            'days_per_week' => PtScheduleService::DAYS_PER_WEEK,
        ]]);
    }

    public function preview(PtScheduleRequest $request): JsonResponse
    {
        $schedule = $this->schedules->draft($request->user()->member, $request->validated());

        return response()->json(['data' => $this->schedules->preview($schedule, $request->user())]);
    }

    public function store(PtScheduleRequest $request): PtScheduleResource
    {
        $schedule = $this->schedules->request($request->user()->member, $request->validated(), $request->user());

        return new PtScheduleResource($schedule->load(self::RELATIONS));
    }

    public function withdraw(Request $request, PtSchedule $schedule): PtScheduleResource
    {
        Gate::authorize('withdraw', $schedule);

        return new PtScheduleResource($this->schedules->withdraw($schedule, $request->user())->load(self::RELATIONS));
    }
}
