import { useCallback, useEffect, useState } from 'react';
import { Badge, Dropdown } from 'react-bootstrap';
import { Link, useNavigate } from 'react-router';
import { http, parseError } from '../api/client';
import { formatDateTime } from '../lib/format';
import { announceNotificationsChanged, onNotificationsChanged } from '../lib/notifications';
import { EmptyState, ErrorState, LoadingState } from './States';

const POLL_MS = 60_000;
const PREVIEW = 6;

/** Chuông thông báo: số chưa đọc cập nhật mỗi phút; mở ra xem các thông báo mới nhất. */
export default function NotificationBell() {
    const navigate = useNavigate();
    const [unread, setUnread] = useState(0);
    const [items, setItems] = useState(null);
    const [error, setError] = useState(null);

    const loadCount = useCallback(async () => {
        try {
            const { data } = await http.get('/api/notifications/unread-count');
            setUnread(data.unread_count);
        } catch {
            // Số đếm chỉ là phụ trợ; lỗi mạng thoáng qua không cần báo.
        }
    }, []);

    useEffect(() => {
        loadCount();
        const timer = setInterval(loadCount, POLL_MS);
        const stop = onNotificationsChanged(loadCount);

        return () => {
            clearInterval(timer);
            stop();
        };
    }, [loadCount]);

    const loadItems = async () => {
        setError(null);

        try {
            const { data } = await http.get('/api/notifications');
            setItems(data.data.slice(0, PREVIEW));
            setUnread(data.unread_count);
        } catch (failure) {
            setError(parseError(failure).message);
        }
    };

    const open = async (notification) => {
        if (!notification.read) {
            try {
                await http.post(`/api/notifications/${notification.id}/read`);
                announceNotificationsChanged();
            } catch {
                // Vẫn chuyển trang; lần mở sau thông báo vẫn hiện là chưa đọc.
            }
        }

        if (notification.link) {
            navigate(notification.link);
        }
    };

    return (
        <Dropdown align="end" onToggle={(isOpen) => isOpen && loadItems()}>
            <Dropdown.Toggle variant="outline-secondary" size="sm" className="position-relative" aria-label={unread ? `Thông báo, ${unread} chưa đọc` : 'Thông báo'}>
                <i className="bi bi-bell" aria-hidden="true" />
                {unread > 0 && (
                    <Badge pill bg="danger" className="position-absolute top-0 start-100 translate-middle">{unread > 99 ? '99+' : unread}</Badge>
                )}
            </Dropdown.Toggle>
            <Dropdown.Menu className="p-0" style={{ width: 'min(22rem, 92vw)' }}>
                <Dropdown.Header className="border-bottom">Thông báo</Dropdown.Header>
                <div style={{ maxHeight: '22rem', overflowY: 'auto' }}>
                    {error && <div className="p-2"><ErrorState message={error} onRetry={loadItems} /></div>}
                    {!error && !items && <LoadingState />}
                    {!error && items?.length === 0 && <EmptyState message="Bạn chưa có thông báo nào." icon="bell-slash" />}
                    {!error && items?.map((notification) => (
                        <button key={notification.id} type="button" className={`dropdown-item text-wrap border-bottom py-2 ${notification.read ? '' : 'bg-body-tertiary'}`} onClick={() => open(notification)}>
                            <div className={notification.read ? '' : 'fw-semibold'}>{notification.title}</div>
                            <div className="small text-secondary">{notification.body}</div>
                            <div className="small text-secondary">{formatDateTime(notification.created_at)}</div>
                        </button>
                    ))}
                </div>
                <Dropdown.Item as={Link} to="/notifications" className="text-center py-2">Xem tất cả</Dropdown.Item>
            </Dropdown.Menu>
        </Dropdown>
    );
}
