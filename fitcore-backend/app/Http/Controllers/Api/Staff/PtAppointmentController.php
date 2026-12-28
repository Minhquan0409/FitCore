<?php

namespace App\Http\Controllers\Api\Staff;

use App\Enums\AccountStatus;
use App\Enums\PtAppointmentStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\PtAppointmentResource;
use App\Models\Member;
use App\Models\PtAppointment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PtAppointmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Lịch hẹn PT cho Admin và huấn luyện viên; huấn luyện viên chỉ thấy hội viên đang phụ trách. */
class PtAppointmentController extends Controller
{
    private const RELATIONS = ['member.user', 'trainer.user', 'record'];

    private const DATETIME = 'Y-m-d\TH:i';

    /** Gói sắp hết hạn trong số ngày này mà còn buổi thì được đánh dấu. */
    private const EXPIRING_DAYS = 7;

    public function __construct(private PtAppointmentService $appointments) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::enum(PtAppointmentStatus::class)],
            'trainer_id' => ['nullable', 'integer'],
            'overdue' => ['nullable', 'boolean'],
        ], attributes: ['from' => 'từ ngày', 'to' => 'đến ngày', 'status' => 'trạng thái']);

        // Đã qua giờ kết thúc mà chưa xác nhận: báo riêng để không bị bộ lọc ngày che mất.
        $overdue = fn (Builder $query) => $query->scheduled()->where('ends_at', '<', now());

        $page = $this->visibleTo($request->user())
            ->with(self::RELATIONS)
            ->when($filters['overdue'] ?? false, $overdue, fn (Builder $query) => $query
                ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('starts_at', '>=', Carbon::createFromFormat('Y-m-d', $from)->startOfDay()))
                ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('starts_at', '<', Carbon::createFromFormat('Y-m-d', $to)->startOfDay()->addDay()))
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status)))
            ->when($filters['trainer_id'] ?? null, fn ($query, $id) => $query->where('trainer_id', $id))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return PtAppointmentResource::collection($page)->additional([
            'overdue_count' => $overdue($this->visibleTo($request->user()))->count(),
        ]);
    }

    /** Hội viên còn buổi PT trong gói đang hiệu lực, gói hết hạn sớm nhất đứng trước. */
    public function members(Request $request): JsonResponse
    {
        $usable = fn ($query) => $query->activeOn()->withPtBalance();
        $trainerId = $this->trainerScope($request->user());

        $page = Member::query()
            ->whereHas('user', fn ($query) => $query->where('status', AccountStatus::Active))
            ->whereHas('subscriptions', $usable)
            ->when($trainerId !== null, fn ($query) => $query->whereHas('currentAssignment', fn ($query) => $query->where('trainer_id', $trainerId)))
            ->with([
                'user',
                'currentAssignment.trainer.user',
                'subscriptions' => fn ($query) => $usable($query)->withPtUsage()->orderBy('end_date'),
            ])
            ->withCount(['ptAppointments as scheduled_count' => fn ($query) => $query->scheduled()])
            ->orderBy($usable(Subscription::query()->selectRaw('min(end_date)')->whereColumn('subscriptions.member_id', 'members.id')))
            ->orderBy('id')
            ->paginate(10);

        return response()->json([
            'data' => $page->getCollection()->map(function (Member $member) {
                $total = $member->subscriptions->sum('pt_sessions');
                $used = $member->subscriptions->sum(fn (Subscription $subscription) => $subscription->ptUsed());
                $endDate = $member->subscriptions->first()->end_date;
                $trainer = $member->currentAssignment?->trainer->user->name;

                return [
                    'id' => $member->id,
                    'member_code' => $member->member_code,
                    'name' => $member->user->name,
                    'trainer_name' => $trainer,
                    'total' => $total,
                    'used' => $used,
                    'remaining' => $total - $used,
                    'scheduled' => (int) $member->scheduled_count,
                    'end_date' => $endDate->toDateString(),
                    'expiring_soon' => $endDate->lte(today()->addDays(self::EXPIRING_DAYS)),
                    'can_schedule' => $trainer !== null && $total - $used > $member->scheduled_count,
                ];
            }),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request): PtAppointmentResource
    {
        $data = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'starts_at' => ['required', 'date_format:'.self::DATETIME],
            'duration_minutes' => ['required', 'integer', Rule::in(PtAppointmentService::DURATIONS)],
            'note' => ['nullable', 'string', 'max:255'],
        ], attributes: ['member_id' => 'hội viên', 'starts_at' => 'giờ bắt đầu', 'duration_minutes' => 'thời lượng', 'note' => 'ghi chú']);

        $member = Member::findOrFail($data['member_id']);
        Gate::authorize('create', [PtAppointment::class, $member]);

        $appointment = $this->appointments->schedule(
            $member,
            $request->user(),
            Carbon::createFromFormat(self::DATETIME, $data['starts_at'])->startOfMinute(),
            (int) $data['duration_minutes'],
            $data['note'] ?? null,
        );

        return new PtAppointmentResource($appointment->load(self::RELATIONS));
    }

    public function complete(Request $request, PtAppointment $appointment): PtAppointmentResource
    {
        Gate::authorize('manage', $appointment);

        return new PtAppointmentResource($this->appointments->complete($appointment, $request->user())->load(self::RELATIONS));
    }

    public function absent(Request $request, PtAppointment $appointment): PtAppointmentResource
    {
        Gate::authorize('manage', $appointment);

        return new PtAppointmentResource($this->appointments->markAbsent($appointment, $request->user())->load(self::RELATIONS));
    }

    public function cancel(Request $request, PtAppointment $appointment): PtAppointmentResource
    {
        Gate::authorize('manage', $appointment);

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], attributes: ['reason' => 'lý do hủy']);

        return new PtAppointmentResource($this->appointments->cancel($appointment, $data['reason'], $request->user())->load(self::RELATIONS));
    }

    /** null là Admin (không giới hạn); huấn luyện viên không có hồ sơ thì không khớp dòng nào. */
    private function trainerScope(User $user): ?int
    {
        return $user->hasRole(Role::Admin) ? null : (int) $user->trainer?->id;
    }

    private function visibleTo(User $user): Builder
    {
        $trainerId = $this->trainerScope($user);

        return PtAppointment::query()->when($trainerId !== null, fn (Builder $query) => $query
            ->where('trainer_id', $trainerId)
            ->whereHas('member.currentAssignment', fn ($query) => $query->where('trainer_id', $trainerId)));
    }
}
