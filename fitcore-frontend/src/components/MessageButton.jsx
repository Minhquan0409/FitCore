import { useCallback, useEffect, useState } from 'react';
import { Badge } from 'react-bootstrap';
import { Link } from 'react-router';
import { http } from '../api/client';
import { useAuth } from '../auth/AuthContext';
import usePolling from '../hooks/usePolling';
import { onMessagesChanged } from '../lib/messages';

const POLL_MS = 30_000;

// Chat hỗ trợ chỉ có giữa hội viên và Admin.
const AREAS = {
    member: { to: '/my/messages', count: '/api/my/messages/unread-count' },
    admin: { to: '/admin/messages', count: '/api/admin/conversations/unread-count' },
};

/** Nút Tin nhắn trên thanh đầu trang, kèm số tin chưa đọc. */
export default function MessageButton() {
    const { user } = useAuth();
    const area = AREAS[user?.role.value];

    return area ? <UnreadLink area={area} /> : null;
}

function UnreadLink({ area }) {
    const [unread, setUnread] = useState(0);

    const load = useCallback(async () => {
        try {
            const { data } = await http.get(area.count);
            setUnread(data.unread_count);
        } catch {
            // Số đếm chỉ là phụ trợ; lỗi mạng thoáng qua không cần báo.
        }
    }, [area]);

    usePolling(load, POLL_MS);
    useEffect(() => onMessagesChanged(load), [load]);

    return (
        <Link to={area.to} className="btn btn-outline-secondary btn-sm position-relative" aria-label={unread ? `Tin nhắn, ${unread} chưa đọc` : 'Tin nhắn'}>
            <i className="bi bi-chat-left-text" aria-hidden="true" />
            {unread > 0 && (
                <Badge pill bg="danger" className="position-absolute top-0 start-100 translate-middle">{unread > 99 ? '99+' : unread}</Badge>
            )}
        </Link>
    );
}
