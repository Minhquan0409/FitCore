<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\PayrollResource;
use App\Models\Payroll;
use App\Models\Trainer;
use App\Services\PayrollService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PayrollController extends Controller
{
    private const PER_PAGE = 12;

    public function __construct(private PayrollService $payrolls) {}

    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('manage', Payroll::class);

        return PayrollResource::collection(Payroll::query()
            ->with('approver')
            ->withSum('items', 'total')
            ->orderByDesc('month')
            ->paginate(self::PER_PAGE));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('manage', Payroll::class);

        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m'), Rule::unique(Payroll::class, 'month')],
            'standard_days' => ['required', 'integer', 'between:1,31'],
        ], [
            'month.before_or_equal' => 'Chưa lập được bảng lương cho tháng chưa tới.',
            'month.unique' => 'Tháng này đã có bảng lương.',
        ], $this->attributeNames());

        $payroll = $this->payrolls->create($data['month'], (int) $data['standard_days'], $request->user());

        return (new PayrollResource($payroll))->response()->setStatusCode(201);
    }

    public function show(Payroll $payroll): PayrollResource
    {
        Gate::authorize('manage', Payroll::class);

        return $this->detail($payroll);
    }

    public function update(Request $request, Payroll $payroll): PayrollResource
    {
        Gate::authorize('manage', Payroll::class);

        $data = $request->validate(['standard_days' => ['required', 'integer', 'between:1,31']], attributes: $this->attributeNames());

        return $this->detail($this->payrolls->updateStandardDays($payroll, (int) $data['standard_days'], $request->user()));
    }

    public function lines(Payroll $payroll, Trainer $trainer): JsonResponse
    {
        Gate::authorize('manage', Payroll::class);

        return response()->json(['data' => $this->payrolls->lines($payroll, $trainer)]);
    }

    public function approve(Request $request, Payroll $payroll): PayrollResource
    {
        Gate::authorize('manage', Payroll::class);

        $data = $request->validate(['expected_total' => ['required', 'integer']], attributes: ['expected_total' => 'tổng tiền']);

        return $this->detail($this->payrolls->approve($payroll, (int) $data['expected_total'], $request->user()));
    }

    /** Mọi thao tác trả lại cả bảng để giao diện luôn hiện số mới nhất. */
    private function detail(Payroll $payroll): PayrollResource
    {
        $payroll = Payroll::query()->with('approver')->withSum('items', 'total')->findOrFail($payroll->id);
        ['rows' => $rows, 'warnings' => $warnings] = $this->payrolls->sheet($payroll);

        return (new PayrollResource($payroll))->additional([
            'rows' => $rows->all(),
            'total' => $rows->sum('total'),
            'warnings' => $warnings,
        ]);
    }

    private function attributeNames(): array
    {
        return [
            'month' => 'tháng', 'standard_days' => 'ngày công chuẩn',
        ];
    }
}
