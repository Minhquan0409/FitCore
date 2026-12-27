<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\ActivityLogPresenter;
use App\Support\ActivityCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Nhật ký thao tác, chỉ Admin và chỉ đọc: không có route sửa hay xóa. */
class ActivityLogController extends Controller
{
    private const PER_PAGE = 20;

    public function __invoke(Request $request, ActivityLogPresenter $presenter): AnonymousResourceCollection
    {
        Gate::authorize('view-audit-logs');

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group' => ['nullable', Rule::in(array_keys(ActivityCatalog::GROUPS))],
            'search' => ['nullable', 'string', 'max:100'],
        ], attributes: ['from' => 'ngày bắt đầu', 'to' => 'ngày kết thúc', 'group' => 'nhóm thao tác', 'search' => 'người thực hiện']);

        $day = fn (string $value) => Carbon::createFromFormat('Y-m-d', $value);

        $logs = ActivityLog::query()
            ->when($filters['from'] ?? null, fn ($query, string $from) => $query->where('created_at', '>=', $day($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($query, string $to) => $query->where('created_at', '<=', $day($to)->endOfDay()))
            ->when($filters['group'] ?? null, fn ($query, string $group) => $query->whereIn('action', ActivityCatalog::actionsIn($group)))
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->whereHas('user', fn ($query) => $query->search($search)))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $logs->setCollection(collect($presenter->present($logs->getCollection())));

        return JsonResource::collection($logs)->additional(['groups' => ActivityCatalog::groupOptions()]);
    }
}
