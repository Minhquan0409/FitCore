<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\CatalogStatus;
use App\Enums\PlanCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMembershipPlanRequest;
use App\Http\Resources\MembershipPlanResource;
use App\Models\GymClass;
use App\Models\MembershipPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Gói tập không bị xóa vì lịch sử đăng ký tham chiếu tới; chỉ ngừng áp dụng.
 */
class MembershipPlanController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', MembershipPlan::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(CatalogStatus::class)],
            'category' => ['nullable', Rule::enum(PlanCategory::class)],
        ]);

        $plans = MembershipPlan::query()
            ->with('gymClass')
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn ($query) => $query->whereLike('name', $like)->orWhereLike('code', $like));
            })
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->catalogOrder()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return MembershipPlanResource::collection($plans);
    }

    /** Toàn bộ gói đang áp dụng, cho ô chọn khi đăng ký. */
    public function options(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', MembershipPlan::class);

        return MembershipPlanResource::collection(
            MembershipPlan::query()->with('gymClass')->where('status', CatalogStatus::Active)->catalogOrder()->get(),
        );
    }

    /** Bộ môn để gắn vào gói lớp; quản lý lớp và lịch học thuộc Bước 9. */
    public function classOptions(): JsonResponse
    {
        Gate::authorize('viewAny', MembershipPlan::class);

        return response()->json([
            'data' => GymClass::query()->where('status', CatalogStatus::Active)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(SaveMembershipPlanRequest $request): MembershipPlanResource
    {
        return new MembershipPlanResource(
            MembershipPlan::create([...$request->validated(), 'status' => CatalogStatus::Active]),
        );
    }

    public function update(SaveMembershipPlanRequest $request, MembershipPlan $plan): MembershipPlanResource
    {
        $plan->update($request->validated());

        return new MembershipPlanResource($plan);
    }

    public function updateStatus(Request $request, MembershipPlan $plan): MembershipPlanResource
    {
        Gate::authorize('update', $plan);

        $data = $request->validate(
            ['status' => ['required', Rule::enum(CatalogStatus::class)]],
            attributes: ['status' => 'trạng thái'],
        );

        $plan->update($data);

        return new MembershipPlanResource($plan);
    }
}
