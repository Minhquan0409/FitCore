<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMemberRequest;
use App\Http\Resources\MemberResource;
use App\Models\Member;
use App\Models\Trainer;
use App\Services\MemberService;
use App\Services\TrainerAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MemberController extends Controller
{
    private const PER_PAGE = 10;

    private const RELATIONS = ['user', 'currentAssignment.trainer.user'];

    public function __construct(private MemberService $members, private TrainerAssignmentService $assignments) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Member::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(AccountStatus::class)],
            // "none": chưa phân công; số: do huấn luyện viên đó phụ trách.
            'trainer' => ['nullable', 'regex:/^(none|[1-9][0-9]*)$/'],
        ]);

        $members = Member::query()
            ->with(self::RELATIONS)
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where(fn ($query) => $query
                ->whereLike('member_code', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereHas('user', fn ($query) => $query->search($search))))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query
                ->whereHas('user', fn ($query) => $query->where('status', $status)))
            ->when($filters['trainer'] ?? null, fn ($query, string $trainer) => $trainer === 'none'
                ? $query->whereDoesntHave('currentAssignment')
                : $query->whereHas('currentAssignment', fn ($query) => $query->where('trainer_id', $trainer)))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return MemberResource::collection($members);
    }

    public function show(Member $member): MemberResource
    {
        Gate::authorize('view', $member);

        return $this->detail($member);
    }

    public function store(SaveMemberRequest $request): MemberResource
    {
        return new MemberResource($this->members->create($request->validated())->load(self::RELATIONS));
    }

    public function update(SaveMemberRequest $request, Member $member): MemberResource
    {
        return new MemberResource($this->members->update($member, $request->validated())->load(self::RELATIONS));
    }

    public function assignTrainer(Request $request, Member $member): MemberResource
    {
        Gate::authorize('assignTrainer', $member);

        $data = $request->validate(
            ['trainer_id' => ['required', 'integer', 'exists:trainers,id']],
            attributes: ['trainer_id' => 'huấn luyện viên'],
        );

        $this->assignments->assign($member, Trainer::findOrFail($data['trainer_id']), $request->user());

        return $this->detail($member);
    }

    public function endAssignment(Member $member): MemberResource
    {
        Gate::authorize('assignTrainer', $member);

        $this->assignments->end($member);

        return $this->detail($member);
    }

    /** Hồ sơ kèm lịch sử phân công, mới nhất trước. */
    private function detail(Member $member): MemberResource
    {
        $member->load([
            ...self::RELATIONS,
            'trainerAssignments' => fn ($query) => $query->orderByDesc('started_at')->orderByDesc('id'),
            'trainerAssignments.trainer.user',
            'trainerAssignments.assigner',
        ]);

        return new MemberResource($member);
    }
}
