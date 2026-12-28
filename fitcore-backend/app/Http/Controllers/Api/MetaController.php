<?php

namespace App\Http\Controllers\Api;

use App\Enums\AccountStatus;
use App\Enums\AttendanceState;
use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\Gender;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PlanCategory;
use App\Enums\PtAppointmentStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\GymClass;
use App\Services\Payments\PaymentFactory;
use App\Services\PtAppointmentService;
use Illuminate\Http\JsonResponse;

/**
 * Dữ liệu danh mục công khai để frontend không phải lặp lại giá trị và nhãn.
 */
class MetaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'name' => config('app.name'),
            'roles' => $this->options(Role::cases()),
            'account_statuses' => $this->options(AccountStatus::cases()),
            'genders' => $this->options(Gender::cases()),
            'catalog_statuses' => $this->options(CatalogStatus::cases()),
            'payment_methods' => $this->options(PaymentMethod::cases()),
            'manual_payment_methods' => $this->options(app(PaymentFactory::class)->manualMethods()),
            'payment_statuses' => $this->options(PaymentStatus::cases()),
            'attendance_states' => $this->options(AttendanceState::cases()),
            'plan_categories' => $this->options(PlanCategory::cases()),
            'class_session_statuses' => $this->options(ClassSessionStatus::cases()),
            'pt_appointment_statuses' => $this->options(PtAppointmentStatus::cases()),
            'pt_durations' => PtAppointmentService::DURATIONS,
            // Bộ môn đang áp dụng, cho ô lọc lịch lớp của mọi vai trò.
            'gym_classes' => GymClass::query()->where('status', CatalogStatus::Active)->orderBy('name')->get(['id', 'name'])
                ->map(fn (GymClass $class) => ['value' => $class->id, 'label' => $class->name])->all(),
        ]);
    }

    private function options(array $cases): array
    {
        return array_map(fn ($case) => [
            'value' => $case->value,
            'label' => $case->label(),
            'color' => $case->color(),
        ], $cases);
    }
}
