import MessageButton from './MessageButton';
import NotificationBell from './NotificationBell';
import UserMenu from './UserMenu';

export default function Topbar({ title, onToggle }) {
    return (
        <header className="fc-topbar d-flex align-items-center gap-3 px-3 px-lg-4 py-2">
            <button type="button" className="btn btn-outline-secondary btn-sm" onClick={onToggle} aria-label="Đóng hoặc mở menu">
                <i className="bi bi-list fs-5" aria-hidden="true" />
            </button>
            <h1 className="h5 mb-0 text-truncate">{title}</h1>
            <div className="d-flex align-items-center gap-2 ms-auto">
                <MessageButton />
                <NotificationBell />
                <UserMenu />
            </div>
        </header>
    );
}
