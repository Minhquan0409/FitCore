import { Link, NavLink } from 'react-router';
import { useAuth } from '../auth/AuthContext';
import Brand from './Brand';

// Chỉ liệt kê trang đã có thật; mục mới được bổ sung cùng từng module.
const items = [
    { to: '/', label: 'Tổng quan', icon: 'house', roles: ['admin', 'trainer', 'member'] },
    { to: '/admin/members', label: 'Hội viên', icon: 'people', roles: ['admin'] },
    { to: '/admin/trainers', label: 'Huấn luyện viên', icon: 'person-badge', roles: ['admin'] },
    { to: '/admin/plans', label: 'Gói tập', icon: 'card-checklist', roles: ['admin'] },
    { to: '/admin/payments', label: 'Thanh toán', icon: 'cash-coin', roles: ['admin'] },
    { to: '/exercises', label: 'Bài tập', icon: 'lightning-charge', roles: ['admin', 'trainer'] },
    { to: '/admin/attendances', label: 'Điểm danh', icon: 'calendar-check', roles: ['admin'] },
    { to: '/admin/classes', label: 'Bộ môn', icon: 'tags', roles: ['admin'] },
    { to: '/admin/class-sessions', label: 'Lịch lớp', icon: 'calendar-week', roles: ['admin'] },
    { to: '/admin/reports', label: 'Báo cáo', icon: 'bar-chart-line', roles: ['admin'] },
    { to: '/announcements', label: 'Gửi thông báo', icon: 'megaphone', roles: ['admin', 'trainer'] },
    { to: '/admin/accounts', label: 'Tài khoản', icon: 'person-gear', roles: ['admin'] },
    { to: '/trainer/members', label: 'Hội viên của tôi', icon: 'people', roles: ['trainer'] },
    { to: '/trainer/schedule', label: 'Lịch dạy', icon: 'calendar-week', roles: ['trainer'] },
    { to: '/my/membership', label: 'Gói tập của tôi', icon: 'card-checklist', roles: ['member'] },
    { to: '/my/attendance', label: 'Điểm danh của tôi', icon: 'calendar-check', roles: ['member'] },
    { to: '/my/classes', label: 'Lớp học', icon: 'calendar-week', roles: ['member'] },
    { to: '/my/workout', label: 'Kế hoạch tập luyện', icon: 'clipboard2-pulse', roles: ['member'] },
    { to: '/my/nutrition', label: 'Dinh dưỡng', icon: 'egg-fried', roles: ['member'] },
    { to: '/my/progress', label: 'Tiến độ', icon: 'graph-up-arrow', roles: ['member'] },
    { to: '/notifications', label: 'Thông báo', icon: 'bell', roles: ['admin', 'trainer', 'member'] },
    { to: '/profile', label: 'Hồ sơ cá nhân', icon: 'person', roles: ['admin', 'trainer', 'member'] },
];

const devItems = import.meta.env.DEV ? [{ to: '/ui', label: 'Thư viện giao diện', icon: 'grid' }] : [];

export default function Sidebar({ onNavigate }) {
    const { user } = useAuth();
    const visible = [...items.filter((item) => item.roles.includes(user?.role.value)), ...devItems];

    return (
        <aside className="fc-sidebar p-3" aria-label="Menu chính">
            <Link to="/" className="d-block fs-4 text-white text-decoration-none text-center mb-4">
                <Brand />
            </Link>
            <nav className="nav nav-pills flex-column gap-1">
                {visible.map((item) => (
                    <NavLink key={item.to} to={item.to} end={item.to === '/'} className="nav-link" title={item.label} onClick={onNavigate}>
                        <i className={`bi bi-${item.icon}`} aria-hidden="true" />
                        <span className="fc-label">{item.label}</span>
                    </NavLink>
                ))}
            </nav>
        </aside>
    );
}
