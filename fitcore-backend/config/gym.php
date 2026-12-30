<?php

// Tên, địa chỉ, điện thoại được in trên phiếu thu.
// Giờ mở cửa theo múi giờ ứng dụng, định dạng HH:MM (hai chữ số); buổi học cũng nằm trong khung giờ này.
return [
    'name' => env('GYM_NAME', 'FITCORE GYM CENTER'),
    'address' => env('GYM_ADDRESS', '87 Lĩnh Nam, Hà Nội'),
    'phone' => env('GYM_PHONE', '0967650576'),
    'opens_at' => env('GYM_OPENS_AT', '05:30'),
    'closes_at' => env('GYM_CLOSES_AT', '22:00'),
    // Hội viên chỉ hủy được chỗ đã đặt trước giờ học ít nhất số giờ này.
    'cancel_before_hours' => (int) env('GYM_CANCEL_BEFORE_HOURS', 2),
    // Hội viên báo nghỉ PT khi còn từ số giờ này trở xuống thì bị trừ buổi; sớm hơn thì được dạy bù.
    'pt_late_notice_hours' => (int) env('GYM_PT_LATE_NOTICE_HOURS', 6),
    // Mua gói cùng nhóm trong số ngày này sau khi hết hạn thì tính là gia hạn (báo cáo giữ chân).
    'renewal_grace_days' => (int) env('GYM_RENEWAL_GRACE_DAYS', 30),
    // Đang có gói mà đủ số ngày này không check-in thì xếp vào nhóm có nguy cơ nghỉ tập.
    'inactive_days' => (int) env('GYM_INACTIVE_DAYS', 14),
    // Chỉ cho môi trường local: scheduler tự sinh điểm danh demo (lệnh demo:attendance).
    'demo_attendance' => (bool) env('GYM_DEMO_ATTENDANCE', false),
];
