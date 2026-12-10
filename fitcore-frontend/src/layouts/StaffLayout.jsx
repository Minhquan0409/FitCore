import { useEffect, useState } from 'react';
import { Outlet } from 'react-router';
import Sidebar from '../components/Sidebar';
import Topbar from '../components/Topbar';

const SIDEBAR_KEY = 'fitcore.sidebarCollapsed';
const DESKTOP = '(min-width: 992px)';

/** Khung của Admin và Huấn luyện viên: sidebar thu gọn được và thanh trên. */
export default function StaffLayout({ title }) {
    const [collapsed, setCollapsed] = useState(() => localStorage.getItem(SIDEBAR_KEY) === '1');
    const [mobileOpen, setMobileOpen] = useState(false);

    useEffect(() => {
        localStorage.setItem(SIDEBAR_KEY, collapsed ? '1' : '0');
    }, [collapsed]);

    useEffect(() => {
        const close = (event) => event.key === 'Escape' && setMobileOpen(false);
        window.addEventListener('keydown', close);

        return () => window.removeEventListener('keydown', close);
    }, []);

    // Desktop: thu gọn sidebar. Mobile: đóng/mở sidebar trượt.
    const toggle = () => {
        if (window.matchMedia(DESKTOP).matches) {
            setCollapsed((value) => !value);
        } else {
            setMobileOpen((value) => !value);
        }
    };

    const classes = [collapsed && 'is-collapsed', mobileOpen && 'is-mobile-open'].filter(Boolean).join(' ');

    return (
        <div className={classes}>
            <Sidebar onNavigate={() => setMobileOpen(false)} />
            <div className="fc-backdrop" onClick={() => setMobileOpen(false)} />

            <div className="fc-main">
                <Topbar title={title} onToggle={toggle} />
                <main className="container-fluid p-3 p-lg-4">
                    <Outlet />
                </main>
            </div>
        </div>
    );
}
