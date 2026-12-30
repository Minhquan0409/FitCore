<?php

namespace App\Support;

/** Nhãn và nhóm của các mã thao tác trong nhật ký. Thêm mã mới thì khai báo ở đây. */
final class ActivityCatalog
{
    public const GROUPS = [
        'account' => 'Tài khoản',
        'profile' => 'Hồ sơ và phân công',
        'plan' => 'Gói tập',
        'subscription' => 'Đăng ký gói',
        'payment' => 'Thanh toán',
        'attendance' => 'Điểm danh',
        'training' => 'Buổi PT và số đo',
        'class' => 'Lớp học',
        'payroll' => 'Lương',
        'announcement' => 'Thông báo',
    ];

    /** mã => [nhóm, nhãn] */
    public const ACTIONS = [
        'user.created' => ['account', 'Tạo tài khoản'],
        'user.updated' => ['account', 'Sửa tài khoản'],
        'user.password_changed' => ['account', 'Đổi mật khẩu'],
        'user.password_reset' => ['account', 'Đặt lại mật khẩu qua email'],
        'user.deactivated' => ['account', 'Khóa tài khoản'],
        'user.activated' => ['account', 'Mở khóa tài khoản'],
        'member.updated' => ['profile', 'Sửa hồ sơ hội viên'],
        'trainer.updated' => ['profile', 'Sửa hồ sơ huấn luyện viên'],
        'trainer.assigned' => ['profile', 'Phân công huấn luyện viên'],
        'trainer.unassigned' => ['profile', 'Kết thúc phân công'],
        'plan.created' => ['plan', 'Thêm gói tập'],
        'plan.updated' => ['plan', 'Sửa gói tập'],
        'plan.status_changed' => ['plan', 'Đổi trạng thái gói tập'],
        'subscription.created' => ['subscription', 'Đăng ký gói'],
        'subscription.suspended' => ['subscription', 'Tạm ngưng gói'],
        'subscription.resumed' => ['subscription', 'Mở lại gói'],
        'subscription.cancelled' => ['subscription', 'Hủy gói'],
        'payment.confirmed' => ['payment', 'Xác nhận thanh toán'],
        'payment.failed' => ['payment', 'Giao dịch thất bại'],
        'payment.cancelled' => ['payment', 'Hủy giao dịch'],
        'payment.refunded' => ['payment', 'Hoàn tiền'],
        'attendance.corrected' => ['attendance', 'Nhập hoặc sửa giờ ra'],
        'pt_appointment.scheduled' => ['training', 'Đặt lịch PT'],
        'pt_appointment.completed' => ['training', 'Hoàn thành lịch PT'],
        'pt_appointment.absent' => ['training', 'Ghi vắng lịch PT'],
        'pt_appointment.cancelled' => ['training', 'Hủy lịch PT'],
        'pt_appointment.absence_reported' => ['training', 'Hội viên báo nghỉ PT'],
        'pt_appointment.substituted' => ['training', 'Đổi người dạy buổi PT'],
        'pt_schedule.requested' => ['training', 'Gửi yêu cầu lịch cố định'],
        'pt_schedule.withdrawn' => ['training', 'Rút yêu cầu lịch cố định'],
        'pt_schedule.approved' => ['training', 'Duyệt lịch cố định'],
        'pt_schedule.rejected' => ['training', 'Từ chối lịch cố định'],
        'pt_session.recorded' => ['training', 'Ghi buổi PT'],
        'pt_session.voided' => ['training', 'Hoàn buổi PT'],
        'progress.updated' => ['training', 'Sửa số đo'],
        'progress.deleted' => ['training', 'Xóa số đo'],
        'class_session.created' => ['class', 'Tạo buổi học'],
        'class_session.updated' => ['class', 'Sửa buổi học'],
        'class_session.cancelled' => ['class', 'Hủy buổi học'],
        'class_booking.created' => ['class', 'Đặt chỗ'],
        'class_booking.cancelled' => ['class', 'Hủy chỗ'],
        'class_session.pay_marked' => ['payroll', 'Chấm buổi dạy'],
        'gym_class.rate_changed' => ['payroll', 'Đổi đơn giá bộ môn'],
        'payroll.settings_updated' => ['payroll', 'Đổi tham số lương'],
        'payroll.created' => ['payroll', 'Lập bảng lương'],
        'payroll.updated' => ['payroll', 'Sửa bảng lương'],
        'payroll.approved' => ['payroll', 'Duyệt bảng lương'],
        'trainer_attendance.saved' => ['payroll', 'Chấm công huấn luyện viên'],
        'trainer_attendance.day_marked' => ['payroll', 'Chấm công cả ngày'],
        'announcement.sent' => ['announcement', 'Gửi thông báo'],
    ];

    /** Mã chưa khai báo thì hiện nguyên mã. */
    public static function label(string $action): string
    {
        return self::ACTIONS[$action][1] ?? $action;
    }

    /** @return list<string> */
    public static function actionsIn(string $group): array
    {
        return array_keys(array_filter(self::ACTIONS, fn (array $action) => $action[0] === $group));
    }

    /** @return list<array{value: string, label: string}> */
    public static function groupOptions(): array
    {
        return array_map(
            fn (string $value, string $label) => ['value' => $value, 'label' => $label],
            array_keys(self::GROUPS),
            self::GROUPS,
        );
    }
}
