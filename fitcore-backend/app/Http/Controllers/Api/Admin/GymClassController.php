<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\CatalogStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveGymClassRequest;
use App\Http\Resources\GymClassResource;
use App\Models\GymClass;
use App\Services\PayrollSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Bộ môn không bị xóa vì buổi học và gói tập tham chiếu tới; chỉ ngừng áp dụng. */
class GymClassController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', GymClass::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(CatalogStatus::class)],
        ]);

        return GymClassResource::collection(GymClass::query()
            ->withCount('sessions')
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->whereLike('name', '%'.addcslashes($search, '%_\\').'%'))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString());
    }

    public function store(SaveGymClassRequest $request, PayrollSettings $payroll): GymClassResource
    {
        $gymClass = new GymClass([...$request->validated(), 'status' => CatalogStatus::Active]);
        $payroll->saveClass($gymClass, $request->user());

        return new GymClassResource($gymClass);
    }

    public function update(SaveGymClassRequest $request, GymClass $gymClass, PayrollSettings $payroll): GymClassResource
    {
        $payroll->saveClass($gymClass->fill($request->validated()), $request->user());

        return new GymClassResource($gymClass);
    }
}
