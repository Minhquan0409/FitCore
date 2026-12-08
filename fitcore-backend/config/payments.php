<?php

return [

    // Cổng VNPay, MoMo giả lập, không có tiền thật. Mặc định chỉ bật ở máy phát triển.
    'simulation' => (bool) env('PAYMENT_SIMULATION', env('APP_ENV') === 'local'),

    // Tài khoản nhận chuyển khoản. Để trống thì hội viên không thấy lựa chọn chuyển khoản.
    'bank' => [
        'name' => env('BANK_NAME'),
        'account_number' => env('BANK_ACCOUNT_NUMBER'),
        'account_holder' => env('BANK_ACCOUNT_HOLDER'),
    ],

];
