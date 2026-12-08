<?php

namespace App\Http\Requests\Admin;

use App\Enums\PaymentMethod;
use App\Services\Payments\PaymentFactory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Số tiền không nhận từ trình duyệt: máy chủ lấy giá của gói đăng ký. */
class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('pay', $this->route('subscription'));
    }

    public function rules(PaymentFactory $methods): array
    {
        $input = $this->input('method');
        $method = is_string($input) ? PaymentMethod::tryFrom($input) : null;

        return [
            'method' => ['required', Rule::enum(PaymentMethod::class)->only($methods->manualMethods())],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:64'],
            'reference' => $method ? $methods->make($method)->referenceRules() : ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'method' => 'phương thức',
            'idempotency_key' => 'mã yêu cầu',
            'reference' => 'mã giao dịch',
            'note' => 'ghi chú',
        ];
    }
}
