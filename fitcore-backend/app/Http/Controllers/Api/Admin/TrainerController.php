<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveTrainerRequest;
use App\Http\Resources\TrainerResource;
use App\Models\Trainer;
use App\Services\TrainerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TrainerController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private TrainerService $trainers) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Trainer::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(AccountStatus::class)],
        ]);

        $trainers = Trainer::query()
            ->with('user')
            ->withCount('currentAssignments')
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where(fn ($query) => $query
                ->whereLike('trainer_code', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereLike('specialization', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereHas('user', fn ($query) => $query->search($search))))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query
                ->whereHas('user', fn ($query) => $query->where('status', $status)))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return TrainerResource::collection($trainers);
    }

    /** Danh sách gọn các huấn luyện viên đang hoạt động, dùng cho ô chọn. */
    public function options(): JsonResponse
    {
        Gate::authorize('viewAny', Trainer::class);

        $trainers = Trainer::query()
            ->whereHas('user', fn ($query) => $query->where('status', AccountStatus::Active))
            ->with('user:id,name')
            ->orderBy('trainer_code')
            ->get(['id', 'user_id', 'trainer_code']);

        return response()->json(['data' => $trainers->map(fn (Trainer $trainer) => [
            'id' => $trainer->id,
            'name' => $trainer->user->name,
            'trainer_code' => $trainer->trainer_code,
        ])]);
    }

    public function show(Trainer $trainer): TrainerResource
    {
        Gate::authorize('view', $trainer);

        return $this->resource($trainer);
    }

    public function store(SaveTrainerRequest $request): TrainerResource
    {
        return $this->resource($this->trainers->create($request->validated()));
    }

    public function update(SaveTrainerRequest $request, Trainer $trainer): TrainerResource
    {
        return $this->resource($this->trainers->update($trainer, $request->validated()));
    }

    private function resource(Trainer $trainer): TrainerResource
    {
        return new TrainerResource($trainer->load('user')->loadCount('currentAssignments'));
    }
}
