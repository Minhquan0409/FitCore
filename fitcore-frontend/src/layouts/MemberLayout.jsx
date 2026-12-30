import { useState } from 'react';
import { Container, Nav, Navbar } from 'react-bootstrap';
import { Link, NavLink, Outlet } from 'react-router';
import Brand from '../components/Brand';
import ChatWidget from '../components/chat/ChatWidget';
import MessageButton from '../components/MessageButton';
import NotificationBell from '../components/NotificationBell';
import UserMenu from '../components/UserMenu';
import useSiteTheme from '../hooks/useSiteTheme';
import { navigationFor } from '../lib/navigation';

// Chuông và menu tài khoản đã nằm sẵn trên thanh đầu trang; /ui chỉ là công cụ lúc phát triển.
const NOT_IN_MENU = ['/notifications', '/profile', '/ui'];

/** Khung khu vực hội viên: menu ngang, dải tiêu đề có ảnh, nội dung và chân trang. */
export default function MemberLayout({ title }) {
    const [open, setOpen] = useState(false);
    const items = navigationFor('member').filter((item) => !NOT_IN_MENU.includes(item.to));

    useSiteTheme();

    return (
        <div className="fc-site d-flex flex-column">
            <Navbar expand="xl" expanded={open} onToggle={setOpen} className="fc-site-header sticky-top" data-bs-theme="dark">
                <Container fluid="xxl">
                    <Link to="/" className="navbar-brand fs-4"><Brand /></Link>
                    <div className="d-flex align-items-center gap-2 ms-auto order-xl-2">
                        <MessageButton />
                        <NotificationBell />
                        <UserMenu />
                    </div>
                    <Navbar.Toggle className="ms-2" aria-controls="fc-member-menu" label="Đóng hoặc mở menu" />
                    <Navbar.Collapse id="fc-member-menu" className="order-xl-1">
                        <Nav as="nav" className="fc-site-nav mx-xl-auto" aria-label="Menu chính">
                            {items.map((item) => (
                                <NavLink key={item.to} to={item.to} end={item.to === '/'} className="nav-link" aria-label={item.label} onClick={() => setOpen(false)}>
                                    {item.short ?? item.label}
                                </NavLink>
                            ))}
                        </Nav>
                    </Navbar.Collapse>
                </Container>
            </Navbar>

            <div className="fc-banner">
                <Container fluid="xxl">
                    <p className="fc-eyebrow mb-1">Train smarter. Live stronger.</p>
                    <h1 className="fc-display mb-0">{title}</h1>
                </Container>
            </div>

            <Container fluid="xxl" as="main" className="py-4 flex-grow-1">
                <Outlet />
            </Container>

            <footer className="fc-site-footer py-4">
                <Container fluid="xxl" className="d-flex flex-wrap justify-content-between gap-2">
                    <Brand />
                    <span className="small text-secondary">Train smarter. Live stronger.</span>
                </Container>
            </footer>

            <ChatWidget />
        </div>
    );
}
