import { useState } from 'react';
import { Button, ListGroup, Nav } from 'react-bootstrap';
import { Link } from 'react-router';
import { http, parseError } from '../api/client';
import Card from '../components/Card';
import Flash from '../components/Flash';
import Pager from '../components/Pager';
import { EmptyState, ErrorState, LoadingState } from '../components/States';
import usePagedList from '../hooks/usePagedList';
import { formatDateTime } from '../lib/format';
import { announceNotificationsChanged } from '../lib/notifications';

/** Hộp thư thông báo của chính người đăng nhập, dùng chung cho mọi vai trò. */
export default function Notifications() {
    const [filter, setFilter] = useState('all');
    const list = usePagedList('/api/notifications', { unread: '' });
    const [flash, setFlash] = useState(null);

    const run = async (request) => {
        try {
            await request();
            announceNotificationsChanged();
            await list.reload();
        } catch (error) {
            setFlash({ variant: 'danger', message: parseError(error).message });
        }
    };

    const changeFilter = (value) => {
        setFilter(value);
        list.filter('unread', value === 'unread' ? '1' : '');
    };

    const unread = list.data?.unread_count ?? 0;

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card
                title="Thông báo"
                actions={<Button size="sm" variant="outline-secondary" disabled={unread === 0} onClick={() => run(() => http.post('/api/notifications/read-all'))}>Đánh dấu tất cả đã đọc</Button>}
            >
                <Nav variant="tabs" className="mb-3" activeKey={filter} onSelect={changeFilter}>
                    <Nav.Item><Nav.Link eventKey="all">Tất cả</Nav.Link></Nav.Item>
                    <Nav.Item><Nav.Link eventKey="unread">Chưa đọc{list.data ? ` (${unread})` : ''}</Nav.Link></Nav.Item>
                </Nav>

                {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
                {!list.error && !list.data && <LoadingState />}
                {!list.error && list.data && list.data.data.length === 0 && (
                    <EmptyState message={filter === 'unread' ? 'Bạn đã đọc hết thông báo.' : 'Bạn chưa có thông báo nào.'} icon="bell-slash" />
                )}
                {!list.error && list.data && list.data.data.length > 0 && (
                    <>
                        <ListGroup variant="flush">
                            {list.data.data.map((notification) => (
                                <ListGroup.Item key={notification.id} className="d-flex flex-wrap justify-content-between align-items-start gap-2 px-0">
                                    <div>
                                        <div className={notification.read ? '' : 'fw-semibold'}>
                                            {!notification.read && <span className="badge text-bg-primary me-2">Mới</span>}
                                            {notification.title}
                                        </div>
                                        <div className="fc-pre-line">{notification.body}</div>
                                        <div className="small text-secondary">
                                            {formatDateTime(notification.created_at)}{notification.sender && ` · Từ ${notification.sender}`}
                                        </div>
                                    </div>
                                    <div className="d-flex gap-2">
                                        {notification.link && notification.kind !== 'announcement' && (
                                            <Link className="btn btn-sm btn-outline-primary" to={notification.link} onClick={() => !notification.read && run(() => http.post(`/api/notifications/${notification.id}/read`))} aria-label={`Xem chi tiết: ${notification.title}`}>Xem</Link>
                                        )}
                                        {!notification.read && (
                                            <Button size="sm" variant="outline-secondary" onClick={() => run(() => http.post(`/api/notifications/${notification.id}/read`))} aria-label={`Đánh dấu đã đọc: ${notification.title}`}>Đã đọc</Button>
                                        )}
                                    </div>
                                </ListGroup.Item>
                            ))}
                        </ListGroup>
                        <Pager meta={list.data.meta} noun="thông báo" onPage={list.goTo} />
                    </>
                )}
            </Card>
        </>
    );
}
