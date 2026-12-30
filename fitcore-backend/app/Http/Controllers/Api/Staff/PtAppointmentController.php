<?php

namespace App\Http\Controllers\Api\Staff;

use App\Enums\AccountStatus;
use App\Enums\PtAppointmentStatus;
use App\Enums\PtScheduleStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\PtAppointmentResource;
use App\Models\Member;
use App\Models\PtAppointment;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\User;
use App\Services\PtAppointmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Lịch hẹn PT cho Admin và huấn luyện viên. Huấn luyện viên thấy buổi của hội viên đang phụ trách
 * (kể cả buổi người khác dạy thay) và buổi mình được phân dạy thay.
 */
class PtAppointmentController extends Controller
{
    private const RELATIONS = ['member.user', 'member.currentAssignment', 'trainer.user', 'originalTrainer.user', 'record', 'makeups'];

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
            'needs_makeup' => ['nullable', 'boolean'],
        ], attributes: ['from' => 'từ ngày', 'to' => 'đến ngày', 'status' => 'trạng thái']);

        // Đã qua giờ kết thúc mà chưa xác nhận: báo riêng để không bị bộ lọc ngày che mất.
        // Huấn luyện viên chỉ bị nhắc buổi do chính mình dạy, và chỉ xếp bù cho hội viên đang phụ trách.
        $trainerId = $this->trainerScope($request->user());
        $overdue = fn (Builder $query) => $query->scheduled()->where('ends_at', '<', now())
            ->when($trainerId !== null, fn (Builder $query) => $query->where('trainer_id', $trainerId));
        $owed = fn (Builder $query) => $query->needsMakeup()
            ->when($trainerId !== null, fn (Builder $query) => $query->whereHas('member.currentAssignment', fn ($query) => $query->where('trainer_id', $trainerId)));

        $page = $this->visibleTo($request->user())
            ->with(self::RELATIONS)
            ->when($filters['overdue'] ?? false, $overdue)
            ->when($filters['needs_makeup'] ?? false, $owed)
            // Hai danh sách việc tồn đọng ở trên không bị bộ lọc ngày che mất.
            ->when(! ($filters['overdue'] ?? false) && ! ($filters['needs_makeup'] ?? false), fn (Builder $query) => $query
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
            'makeup_count' => $owed($this->visibleTo($request->user()))->count(),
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
                'ptSchedules' => fn ($query) => $query->where('status', PtScheduleStatus::Approved),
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
                    'fixed_schedule' => $member->ptSchedules->first()?->summary(),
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
            'makeup_of_id' => ['nullable', 'integer'],
        ], attributes: ['member_id' => 'hội viên', 'starts_at' => 'giờ bắt đầu', 'duration_minutes' => 'thời lượng', 'note' => 'ghi chú']);

        $member = Member::findOrFail($data['member_id']);
        Gate::authorize('create', [PtAppointment::class, $member]);

        $appointment = $this->appointments->schedule(
            $member,
            $request->user(),
            Carbon::createFromFormat(self::DATETIME, $data['starts_at'])->startOfMinute(),
            (int) $data['duration_minutes'],
            $data['note'] ?? null,
            isset($data['makeup_of_id']) ? (int) $data['makeup_of_id'] : null,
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

    public function substitute(Request $request, PtAppointment $appointment): PtAppointmentResource
    {
        Gate::authorize('substitute', $appointment);

        $data = $request->validate([
            'trainer_id' => ['required', 'integer', 'exists:trainers,id'],
            'reason' => ['required', 'string', 'max:255'],
        ], attributes: ['trainer_id' => 'huấn luyện viên', 'reason' => 'lý do']);

        $appointment = $this->appointments->substitute($appointment, Trainer::findOrFail($data['trainer_id']), $data['reason'], $request->user());

        return new PtAppointmentResource($appointment->load(self::RELATIONS));
    }

    /** null là Admin (không giới hạn); huấn luyện viên không có hồ sơ thì không khớp dòng nào. */
    private function trainerScope(User $user): ?int
    {
        return $user->hasRole(Role::Admin) ? null : (int) $user->trainer?->id;
    }

    private function visibleTo(User $user): Builder
    {
        $trainerId = $this->trainerScope($user);

        $assigned = fn (Builder $query) => $query->whereHas('member.currentAssignment', fn ($query) => $query->where('trainer_id', $trainerId));

        return PtAppointment::query()->when($trainerId !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('trainer_id', $trainerId)
                ->where(fn (Builder $query) => $query->whereNotNull('original_trainer_id')->orWhere($assigned)))
            ->orWhere(fn (Builder $query) => $assigned($query->where('original_trainer_id', $trainerId)))));
    }
}
