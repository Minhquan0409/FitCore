<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PtAppointmentResource;
use App\Models\PtAppointment;
use App\Services\PtAppointmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Lịch hẹn PT của chính hội viên đang đăng nhập: xem và báo nghỉ. */
class MyPtAppointmentController extends Controller
{
    private const RELATIONS = ['member.user', 'trainer.user', 'originalTrainer.user', 'record', 'makeups'];

    public function __construct(private PtAppointmentService $appointments) {}

    /** scope=upcoming: buổi sắp tới, gần nhất trước; scope=history: phần còn lại, mới nhất trước. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $member = $request->user()->member;
        abort_if($member === null, 404);

        $data = $request->validate(['scope' => ['nullable', Rule::in(['upcoming', 'history'])]]);
        $scope = $data['scope'] ?? null;
        $upcoming = fn ($query) => $query->scheduled()->where('ends_at', '>=', now());

        $page = $member->ptAppointments()
            ->with(self::RELATIONS)
            ->when($scope === 'upcoming', fn ($query) => $upcoming($query)->orderBy('starts_at')->orderBy('id'))
            ->when($scope === 'history', fn ($query) => $query->whereNot(fn ($query) => $upcoming($query)))
            ->when($scope !== 'upcoming', fn ($query) => $query->orderByDesc('starts_at')->orderByDesc('id'))
            ->paginate(10)
            ->withQueryString();

        return PtAppointmentResource::collection($page)->additional(['notice_hours' => config('gym.pt_late_notice_hours')]);
    }

    public function reportAbsence(Request $request, PtAppointment $appointment): PtAppointmentResource
    {
        Gate::authorize('reportAbsence', $appointment);

        return new PtAppointmentResource($this->appointments->reportAbsence($appointment, $request->user())->load(self::RELATIONS));
    }
}
