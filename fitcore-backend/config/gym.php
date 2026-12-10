<?php

// Giờ mở cửa theo múi giờ ứng dụng, định dạng HH:MM (hai chữ số); buổi học cũng nằm trong khung giờ này.
return [
    'opens_at' => env('GYM_OPENS_AT', '05:30'),
    'closes_at' => env('GYM_CLOSES_AT', '22:00'),
    // Hội viên chỉ hủy được chỗ đã đặt trước giờ học ít nhất số giờ này.
    'cancel_before_hours' => (int) env('GYM_CANCEL_BEFORE_HOURS', 2),
];
