# FitCore Backend (API)

Laravel 13 · PHP 8.3 · MariaDB · Sanctum

## Cài đặt

1. Bật MariaDB (XAMPP, cổng 3307) và tạo hai database `fitcore`, `fitcore_test` (utf8mb4).
2. Trong thư mục này:

   ```bash
   composer install
   cp .env.example .env      # sửa thông tin database nếu khác
   php artisan key:generate
   php artisan migrate
   php artisan db:seed
   php artisan serve
   ```

API chạy tại http://127.0.0.1:8000, dưới tiền tố `/api`.

`FRONTEND_URL` và `SANCTUM_STATEFUL_DOMAINS` trong `.env` phải khớp địa chỉ của frontend.

## Tài khoản demo

`admin@fitcore.test`, `trainer@fitcore.test`, `member@fitcore.test`.
Mật khẩu lấy từ `SEED_PASSWORD`, mặc định `password`. Chỉ dùng ở môi trường phát triển.
Tài khoản Admin mới được tạo tại trang **Tài khoản** của giao diện.

## Thanh toán của hội viên trên web

### Cổng VNPay và MoMo giả lập

Hội viên chọn gói (hoặc bấm **Thanh toán ngay** ở đơn chờ), tại trang thanh toán chọn **VNPay** hoặc **MoMo**
rồi bấm **Xác nhận & Thanh toán**. Giao dịch thành công ngay, gói được kích hoạt và Admin xem tại trang **Thanh toán**.
Không gọi ra ngoài, không có tiền thật, không hỏi số thẻ, PIN hay mật khẩu ví.
Giao diện không ghi chữ "mô phỏng", nên người demo cần tự nói rõ đây là cổng giả lập.

Mỗi cổng là một Adapter (`MockVnpayAdapter`, `MockMomoAdapter`) theo interface `PaymentGateway`, chọn qua `PaymentFactory`.

Mặc định bật khi `APP_ENV=local`. Đặt `PAYMENT_SIMULATION=true` hoặc `false` để ép bật, tắt.
Không bật trên hệ thống thu tiền thật, vì hội viên kích hoạt được gói mà không trả tiền.

### Chuyển khoản (tùy chọn)

Điền `BANK_NAME`, `BANK_ACCOUNT_NUMBER`, `BANK_ACCOUNT_HOLDER` vào `.env` rồi khởi động lại `php artisan serve`.
Hội viên khai mã giao dịch ngân hàng, Admin đối chiếu sao kê rồi xác nhận. Bỏ trống thì không hiện.

## Đặt lại mật khẩu khi phát triển

`MAIL_MAILER=log` nên email không được gửi đi. Nội dung email, gồm liên kết đặt lại,
nằm trong `storage/logs/laravel.log`. Muốn gửi thật cần cấu hình SMTP.

## Khi triển khai thật

Đặt `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true` (chạy HTTPS),
`FRONTEND_URL` và `SANCTUM_STATEFUL_DOMAINS` theo tên miền thật. Không nạp dữ liệu demo.

## Kiểm thử

```bash
php artisan test
```

Test dùng database `fitcore_test` và xóa dữ liệu trong đó mỗi lần chạy.
