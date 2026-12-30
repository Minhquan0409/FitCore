<?php

namespace App\Http\Controllers\Api;

use App\Enums\PayrollStatus;
use App\Http\Controllers\Controller;
use App\Models\PayrollItem;
use App\Models\Trainer;
use App\Services\PayrollService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Phiếu lương của chính huấn luyện viên đang đăng nhập; bảng nháp không hiện. */
class TrainerPayslipController extends Controller
{
    private const PER_PAGE = 12;

    public function __construct(private PayrollService $payrolls) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->own($this->trainer($request))
            ->join('payrolls', 'payrolls.id', '=', 'payroll_items.payroll_id')
            ->orderByDesc('payrolls.month')
            ->select('payroll_items.*')
            ->paginate(self::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())->map(fn (PayrollItem $item) => $this->slip($item))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, int $payroll): JsonResponse
    {
        $trainer = $this->trainer($request);
        $item = $this->own($trainer)->where('payroll_id', $payroll)->firstOrFail();

        return response()->json(['data' => [...$this->slip($item), ...$this->payrolls->lines($item->payroll, $trainer)]]);
    }

    private function trainer(Request $request): Trainer
    {
        return $request->user()->trainer()->firstOrFail();
    }

    private function own(Trainer $trainer): Builder
    {
        return PayrollItem::query()
            ->with('payroll', 'trainer.user')
            ->where('trainer_id', $trainer->id)
            ->whereHas('payroll', fn (Builder $query) => $query->where('status', PayrollStatus::Approved));
    }

    private function slip(PayrollItem $item): array
    {
        return [
            'payroll_id' => $item->payroll_id,
            'label' => $item->payroll->label(),
            'standard_days' => $item->payroll->standard_days,
            'approved_at' => $item->payroll->approved_at->toIso8601String(),
            ...$this->payrolls->storedRow($item),
        ];
    }
}
