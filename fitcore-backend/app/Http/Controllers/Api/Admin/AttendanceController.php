<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\AttendanceState;
use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Models\Member;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    private const PER_PAGE = 10;

    private const RELATIONS = ['member.user', 'recorder', 'latestLog.user'];

    public function __construct(private AttendanceService $attendances) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Attendance::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::enum(AttendanceState::class)],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'member' => ['nullable', 'integer', 'min:1'],
        ], attributes: ['date' => 'ngày', 'state' => 'trạng thái']);

        $records = Attendance::query()
            ->with(self::RELATIONS)
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query
                ->whereHas('member', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('member_code', '%'.addcslashes($search, '%_\\').'%')
                    ->orWhereHas('user', fn ($query) => $query->search($search)))))
            ->when($filters['state'] ?? null, fn ($query, string $state) => $query->inState(AttendanceState::from($state)))
            ->when($filters['date'] ?? null, function ($query, string $date) {
                $day = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();

                $query->where('checked_in_at', '>=', $day)->where('checked_in_at', '<', $day->copy()->addDay());
            })
            ->when($filters['member'] ?? null, fn ($query, $member) => $query->where('member_id', $member))
            ->orderByDesc('checked_in_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Số liệu toàn phòng tập, không phụ thuộc bộ lọc.
        return AttendanceResource::collection($records)->additional(['summary' => [
            'today' => Attendance::where('checked_in_at', '>=', today())->count(),
            'inside' => Attendance::query()->inState(AttendanceState::Inside)->count(),
            'forgotten' => Attendance::query()->inState(AttendanceState::Forgotten)->count(),
        ]]);
    }

    /** Check-in; giờ vào do máy chủ quyết định. */
    public function store(Request $request, Member $member): AttendanceResource
    {
        Gate::authorize('create', Attendance::class);

        return $this->resource($this->attendances->checkIn($member, $request->user()));
    }

    public function checkOut(Attendance $attendance): AttendanceResource
    {
        Gate::authorize('update', $attendance);

        return $this->resource($this->attendances->checkOut($attendance));
    }

    public function correct(Request $request, Attendance $attendance): AttendanceResource
    {
        Gate::authorize('update', $attendance);

        // Giờ theo múi giờ ứng dụng, đúng định dạng của ô datetime-local.
        $data = $request->validate([
            'checked_out_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'reason' => ['required', 'string', 'max:200'],
        ], attributes: ['checked_out_at' => 'giờ ra', 'reason' => 'lý do']);

        return $this->resource($this->attendances->correct(
            $attendance,
            Carbon::createFromFormat('Y-m-d\TH:i', $data['checked_out_at'])->startOfMinute(),
            $data['reason'],
            $request->user(),
        ));
    }

    private function resource(Attendance $attendance): AttendanceResource
    {
        return new AttendanceResource($attendance->load(self::RELATIONS));
    }
}
