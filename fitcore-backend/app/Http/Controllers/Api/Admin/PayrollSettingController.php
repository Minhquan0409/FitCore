<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payroll;
use App\Services\PayrollSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PayrollSettingController extends Controller
{
    public function __construct(private PayrollSettings $settings) {}

    public function show(): JsonResponse
    {
        Gate::authorize('manage', Payroll::class);

        return $this->current();
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize('manage', Payroll::class);

        $money = ['required', 'integer', 'between:0,1000000000'];
        $data = $request->validate(
            array_fill_keys(array_keys(config('payroll.defaults')), $money),
            attributes: [
                'base_salary' => 'lương cơ bản', 'allowance' => 'phụ cấp', 'pt_rate' => 'đơn giá buổi PT',
                'attendance_bonus' => 'thưởng chuyên cần', 'late_deduction' => 'mức giảm mỗi ngày muộn',
            ],
        );

        $this->settings->update($data, $request->user());

        return $this->current();
    }

    private function current(): JsonResponse
    {
        return response()->json(['data' => $this->settings->all()]);
    }
}
