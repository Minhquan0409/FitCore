# FitCore – Gym Management System

**TRAIN SMARTER. LIVE STRONGER.**

FitCore là ứng dụng web quản lý phòng Gym, thực hiện trong khuôn khổ đồ án tốt nghiệp ngành Công nghệ thông tin.
Hệ thống hỗ trợ ba vai trò: **Admin**, **Trainer** và **Member**.

Kiến trúc tách đôi: backend Laravel chỉ cung cấp REST API (JSON), frontend React là ứng dụng một trang (SPA) gọi API qua cookie phiên của Laravel Sanctum. Quy tắc nghiệp vụ và phân quyền luôn được thực thi ở backend.

## Công nghệ

| Phần | Công nghệ |
|---|---|
| Backend | PHP 8.3, Laravel 13, Laravel Sanctum, Eloquent ORM |
| Cơ sở dữ liệu | MariaDB (cổng 3307 trong cấu hình mẫu) |
| Frontend | React 19, Vite, React Router, React-Bootstrap (Bootstrap 5), Axios, Chart.js |
| Kiểm thử | PHPUnit (backend); Vitest và Testing Library (frontend) |
| Trợ lý chat (tùy chọn) | Google Gemini, tắt mặc định |

## Cấu trúc thư mục

| Thư mục | Nội dung |
|---|---|
| [`fitcore-backend/`](fitcore-backend/) | Laravel API: controller, service, model, enum, migration, seeder, test |
| [`fitcore-frontend/`](fitcore-frontend/) | React SPA: trang theo vai trò, thành phần giao diện, test |
| [`docs/`](docs/) | Tài liệu phân tích, thiết kế và kế hoạch |

Trong backend, controller chỉ nhận yêu cầu và trả JSON. Nghiệp vụ nằm ở `app/Services`, trạng thái nằm ở `app/Enums`. Thanh toán dùng Strategy và Adapter (`app/Services/Payments`), báo cáo nằm ở `app/Services/Reports`, trợ lý chat nằm ở `app/Services/Ai`.

## Chức năng theo vai trò

**Admin**
- Dashboard tổng quan; quản lý tài khoản, hội viên, huấn luyện viên.
- Quản lý gói tập (Gym, PT, Combo, lớp bộ môn); đăng ký, gia hạn, tạm ngưng, hủy gói.
- Quản lý thanh toán và giao dịch, in phiếu thu.
- Điểm danh (check-in, check-out), lớp học và lịch lớp.
- Báo cáo: doanh thu, hội viên, điểm danh, huấn luyện viên, lớp học.
- Thông báo và danh mục bài tập.
- Chat hỗ trợ: xem và trả lời tin nhắn của hội viên.

**Trainer**
- Dashboard, danh sách hội viên được phân công (chỉ thấy hội viên thuộc phạm vi của mình).
- Kế hoạch tập luyện, kế hoạch dinh dưỡng, theo dõi tiến độ.
- Lịch dạy và lịch PT; gửi thông báo.

**Member**
- Đăng ký tài khoản, mua gói trực tuyến, xem đơn chờ thanh toán và phiếu thu.
- Xem gói hiện tại, lịch sử điểm danh, kế hoạch tập luyện, thực đơn, tiến độ.
- Xem và đặt hoặc hủy lớp học; nhận thông báo.
- Nhắn tin với quản trị viên phòng tập.
- Trợ lý chat AI hỏi đáp về dữ liệu của chính mình (tùy chọn, xem bên dưới).

**Chung:** đăng nhập, quên và đặt lại mật khẩu, hồ sơ cá nhân, trang chủ công khai, thông báo nội bộ.

Tình trạng triển khai chi tiết theo từng bước nằm ở [docs/03-ke-hoach-trien-khai.md](docs/03-ke-hoach-trien-khai.md).

## Yêu cầu môi trường

- PHP 8.3 trở lên và Composer
- Node.js và npm
- MariaDB hoặc MySQL (cấu hình mẫu dùng MariaDB ở cổng **3307**, đổi trong `.env` nếu máy bạn khác)

## Cài đặt và chạy

Cần chạy **cả backend và frontend** cùng lúc.

### 1. Backend

Tạo hai database `fitcore` và `fitcore_test` (utf8mb4), rồi:

```bash
cd fitcore-backend
composer install
cp .env.example .env        # sửa DB_PORT, DB_USERNAME, DB_PASSWORD nếu cần
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve           # http://127.0.0.1:8000
```

`FRONTEND_URL` và `SANCTUM_STATEFUL_DOMAINS` trong `.env` phải khớp địa chỉ frontend.

### 2. Frontend

```bash
cd fitcore-frontend
npm install
npm run dev                 # http://localhost:5173
```

Mở http://localhost:5173. Vite chuyển tiếp `/api` và `/sanctum` sang backend (đổi địa chỉ backend bằng biến môi trường `BACKEND_URL`).

### 3. Tài khoản demo

Sau `php artisan db:seed`:

| Vai trò | Email |
|---|---|
| Admin | `admin@fitcore.test` |
| Trainer | `trainer@fitcore.test` |
| Member | `member@fitcore.test` |

Mật khẩu lấy từ biến `SEED_PASSWORD`, mặc định là `password`. Chỉ dùng ở môi trường phát triển, không nạp dữ liệu demo lên hệ thống thật.

### 4. Tác vụ định kỳ (tùy chọn)

Khi phát triển, chạy `php artisan schedule:work`. Khi triển khai, đặt cron chạy `php artisan schedule:run` mỗi phút. Hiện có hai tác vụ:
- `memberships:notify-expired`: thông báo gói hết hạn (00:10 hằng ngày).
- `chat:purge-history`: xóa lịch sử chat quá hạn (03:00 hằng ngày).

## Cấu hình đáng chú ý trong `.env`

| Biến | Ý nghĩa |
|---|---|
| `PAYMENT_SIMULATION` | Bật cổng VNPay, MoMo **giả lập** (không có tiền thật). Mặc định chỉ bật khi `APP_ENV=local`. Không bật trên hệ thống thu tiền thật. |
| `BANK_NAME`, `BANK_ACCOUNT_NUMBER`, `BANK_ACCOUNT_HOLDER` | Tài khoản nhận chuyển khoản; bỏ trống thì không hiện. |
| `GYM_NAME`, `GYM_ADDRESS`, `GYM_PHONE` | Thông tin phòng tập in trên phiếu thu. |
| `GYM_OPENS_AT`, `GYM_CLOSES_AT` | Giờ mở cửa; ngoài khung này không nhận check-in. |
| `MAIL_MAILER` | Mặc định `log`: email ghi vào `storage/logs/laravel.log` (kể cả liên kết đặt lại mật khẩu). Muốn gửi thật cần cấu hình SMTP. |
| `AI_CHAT_ENABLED`, `GEMINI_API_KEY` | Bật trợ lý chat AI. Mặc định tắt. |

**Thanh toán trực tuyến:** VNPay và MoMo trong dự án là cổng giả lập (Adapter `MockVnpayAdapter`, `MockMomoAdapter`), chưa tích hợp nhà cung cấp thật (chưa có xác minh chữ ký, callback/webhook). Khi demo cần nói rõ điều này.

**Trợ lý chat AI:** chỉ đọc dữ liệu của chính hội viên đang đăng nhập, yêu cầu hội viên đồng ý trước khi dùng, lịch sử tự xóa sau 30 ngày. Gói miễn phí của Google dùng nội dung gửi lên để cải thiện sản phẩm, nên chỉ chạy thử với dữ liệu giả. Chi tiết: [docs/04-tro-ly-chat-ai.md](docs/04-tro-ly-chat-ai.md).

## Kiểm thử

```bash
# Backend (dùng database fitcore_test và xóa dữ liệu trong đó mỗi lần chạy)
cd fitcore-backend
php artisan test

# Frontend
cd fitcore-frontend
npm test
npm run build
```

Thư viện component giao diện (chỉ khi phát triển): http://localhost:5173/ui

## Triển khai thật

- Đặt `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true` (chạy HTTPS).
- Đặt `FRONTEND_URL` và `SANCTUM_STATEFUL_DOMAINS` theo tên miền thật.
- Không nạp dữ liệu demo; không bật `PAYMENT_SIMULATION`.
- Không commit `.env` hoặc khóa API.

## Tài liệu

| File | Nội dung |
|---|---|
| [docs/01-hien-trang-va-yeu-cau.md](docs/01-hien-trang-va-yeu-cau.md) | Hiện trạng và yêu cầu |
| [docs/02-kien-truc-erd-phan-quyen.md](docs/02-kien-truc-erd-phan-quyen.md) | Kiến trúc, ERD, ma trận phân quyền |
| [docs/03-ke-hoach-trien-khai.md](docs/03-ke-hoach-trien-khai.md) | Kế hoạch triển khai 11 bước |
| [docs/04-tro-ly-chat-ai.md](docs/04-tro-ly-chat-ai.md) | Trợ lý chat AI |
| [docs/08-chat-ho-tro.md](docs/08-chat-ho-tro.md) | Chat hỗ trợ giữa hội viên và Admin |
| [fitcore-backend/README.md](fitcore-backend/README.md) | Hướng dẫn riêng cho backend |
| [fitcore-frontend/README.md](fitcore-frontend/README.md) | Hướng dẫn riêng cho frontend |
