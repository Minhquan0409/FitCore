<?php

use App\Enums\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

// Phục vụ thư viện giao diện của frontend; không được nạp ở production.
Route::prefix('ui')->name('api.ui.')->group(function () {
    Route::post('/validate', function (Request $request) {
        $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:255'],
        ], attributes: ['name' => 'họ tên', 'method' => 'phương thức', 'note' => 'ghi chú']);

        return response()->json(['message' => 'Dữ liệu hợp lệ.']);
    })->name('validate');

    Route::post('/confirm', fn () => response()->json(['message' => 'Đã xác nhận thao tác.']))->name('confirm');
});
