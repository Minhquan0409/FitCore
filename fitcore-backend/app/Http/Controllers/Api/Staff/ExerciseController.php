<?php

namespace App\Http\Controllers\Api\Staff;

use App\Enums\CatalogStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SaveExerciseRequest;
use App\Http\Resources\ExerciseResource;
use App\Models\Exercise;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Thư viện bài tập dùng chung; không có xóa, bài tập chỉ ngừng áp dụng. */
class ExerciseController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Exercise::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(CatalogStatus::class)],
        ]);

        $exercises = Exercise::query()
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where(fn ($query) => $query
                ->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereLike('muscle_group', '%'.addcslashes($search, '%_\\').'%')))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return ExerciseResource::collection($exercises);
    }

    /** Bài tập đang áp dụng để chọn khi lập kế hoạch. */
    public function options(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Exercise::class);

        return ExerciseResource::collection(Exercise::query()->where('status', CatalogStatus::Active)->orderBy('name')->get());
    }

    public function store(SaveExerciseRequest $request): JsonResponse
    {
        $exercise = Exercise::create([...$request->validated(), 'status' => CatalogStatus::Active]);

        return (new ExerciseResource($exercise))->response()->setStatusCode(201);
    }

    public function update(SaveExerciseRequest $request, Exercise $exercise): ExerciseResource
    {
        $exercise->update($request->validated());

        return new ExerciseResource($exercise);
    }
}
