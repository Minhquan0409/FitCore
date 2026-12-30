// Chỉ liệt kê trang đã có thật; mục mới được bổ sung cùng từng module.
// `short` là nhãn gọn cho thanh menu ngang của hội viên.
const items = [
    { to: '/', label: 'Tổng quan', icon: 'house', roles: ['admin', 'trainer', 'member'] },
    { to: '/admin/members', label: 'Hội viên', icon: 'people', roles: ['admin'] },
    { to: '/admin/trainers', label: 'Huấn luyện viên', icon: 'person-badge', roles: ['admin'] },
    { to: '/admin/messages', label: 'Tin nhắn', icon: 'chat-left-text', roles: ['admin'] },
    { to: '/trainer/members', label: 'Hội viên của tôi', icon: 'people', roles: ['trainer'] },
    { to: '/admin/plans', label: 'Gói tập', icon: 'card-checklist', roles: ['admin'] },
    { to: '/admin/payments', label: 'Thanh toán', icon: 'cash-coin', roles: ['admin'] },
    { to: '/admin/trainer-attendance', label: 'Chấm công HLV', icon: 'person-check', roles: ['admin'] },
    { to: '/admin/payrolls', label: 'Bảng lương', icon: 'wallet2', roles: ['admin'] },
    { to: '/admin/attendances', label: 'Điểm danh', icon: 'calendar-check', roles: ['admin'] },
    { to: '/admin/classes', label: 'Bộ môn', icon: 'tags', roles: ['admin'] },
    { to: '/admin/class-sessions', label: 'Lịch lớp', icon: 'calendar-week', roles: ['admin'] },
    { to: '/trainer/schedule', label: 'Lịch dạy', icon: 'calendar-week', roles: ['trainer'] },
    { to: '/trainer/payslips', label: 'Lương của tôi', icon: 'wallet2', roles: ['trainer'] },
    { to: '/pt-schedule', label: 'Lịch PT', icon: 'person-arms-up', roles: ['admin', 'trainer'] },
    { to: '/exercises', label: 'Bài tập', icon: 'lightning-charge', roles: ['admin', 'trainer'] },
    { to: '/my/membership', label: 'Gói tập của tôi', short: 'Gói tập', icon: 'card-checklist', roles: ['member'] },
    { to: '/my/pt', label: 'Lịch PT', icon: 'person-arms-up', roles: ['member'] },
    { to: '/my/attendance', label: 'Điểm danh của tôi', short: 'Điểm danh', icon: 'calendar-check', roles: ['member'] },
    { to: '/my/classes', label: 'Lớp học', icon: 'calendar-week', roles: ['member'] },
    { to: '/my/workout', label: 'Kế hoạch tập luyện', short: 'Tập luyện', icon: 'clipboard2-pulse', roles: ['member'] },
    { to: '/my/nutrition', label: 'Dinh dưỡng', icon: 'egg-fried', roles: ['member'] },
    { to: '/my/progress', label: 'Tiến độ', icon: 'graph-up-arrow', roles: ['member'] },
    { to: '/admin/reports', label: 'Báo cáo', icon: 'bar-chart-line', roles: ['admin'] },
    { to: '/admin/accounts', label: 'Tài khoản', icon: 'person-gear', roles: ['admin'] },
    { to: '/announcements', label: 'Gửi thông báo', icon: 'megaphone', roles: ['admin', 'trainer'] },
    { to: '/notifications', label: 'Thông báo', icon: 'bell', roles: ['admin', 'trainer', 'member'] },
    { to: '/profile', label: 'Hồ sơ cá nhân', icon: 'person', roles: ['admin', 'trainer', 'member'] },
    { to: '/admin/activity-logs', label: 'Nhật ký thao tác', icon: 'clock-history', roles: ['admin'] },
];

const devItems = import.meta.env.DEV ? [{ to: '/ui', label: 'Thư viện giao diện', short: 'UI', icon: 'grid' }] : [];

export const navigationFor = (role) => [...items.filter((item) => item.roles.includes(role)), ...devItems];
