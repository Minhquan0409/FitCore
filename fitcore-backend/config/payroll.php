<?php

// Lương huấn luyện viên (docs/07). Đây là giá trị mặc định; Admin sửa thì lưu vào bảng settings.
return [
    'defaults' => [
        'base_salary' => 7_000_000,
        'allowance' => 500_000,
        'pt_rate' => 100_000,
        'attendance_bonus' => 300_000,
        'late_deduction' => 50_000,
    ],
    // Giờ vào ca 08:00; đến sau mốc này là đi muộn.
    'late_after' => '08:15',
    // Đơn giá lớp của các bộ môn có sẵn: [tiền dạy, thưởng đúng giờ]. Bộ môn khác do Admin đặt.
    'class_rates' => [
        'Yoga cơ bản' => [120_000, 30_000],
        'Yoga' => [120_000, 30_000],
        'Zumba' => [90_000, 30_000],
        'Kickboxing' => [100_000, 30_000],
    ],
];
