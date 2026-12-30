import { useEffect } from 'react';
import { Badge, Col, ListGroup, Row } from 'react-bootstrap';
import { Link, useParams } from 'react-router';
import Card from '../../components/Card';
import MessageThread from '../../components/messages/MessageThread';
import Pager from '../../components/Pager';
import SearchForm from '../../components/SearchForm';
import { EmptyState, ErrorState, LoadingState } from '../../components/States';
import usePagedList from '../../hooks/usePagedList';
import usePolling from '../../hooks/usePolling';
import { formatDateTime } from '../../lib/format';
import { onMessagesChanged } from '../../lib/messages';

const POLL_MS = 15_000;

/** Hộp thư hỗ trợ: danh sách hội thoại bên trái, khung chat bên phải; màn hình nhỏ hiện lần lượt từng phần. */
export default function Messages() {
    const { memberId } = useParams();
    const list = usePagedList('/api/admin/conversations', { search: '' });
    const { reload } = list;

    // Lần tải đầu đã do usePagedList thực hiện.
    usePolling(reload, POLL_MS, { immediate: false });
    useEffect(() => onMessagesChanged(reload), [reload]);

    return (
        <Row>
            <Col lg={4} className={memberId ? 'd-none d-lg-block' : ''}>
                <Card title="Hội thoại">
                    <SearchForm label="Tìm hội viên" placeholder="Tên, email, SĐT, mã" onSearch={(value) => list.filter('search', value)} />
                    <ConversationList list={list} activeId={memberId} />
                </Card>
            </Col>
            <Col lg={8} className={memberId ? '' : 'd-none d-lg-block'}>
                <Card>
                    {memberId ? (
                        <MessageThread
                            key={memberId}
                            url={`/api/admin/members/${encodeURIComponent(memberId)}/messages`}
                            memberSide={false}
                            emptyMessage="Chưa có tin nhắn nào với hội viên này."
                            renderHeader={(member) => <ThreadHeader member={member} />}
                        />
                    ) : (
                        <EmptyState message="Chọn một hội thoại để xem. Muốn nhắn trước, mở trang chi tiết hội viên và bấm “Nhắn tin”." icon="chat-left-text" />
                    )}
                </Card>
            </Col>
        </Row>
    );
}

function ConversationList({ list, activeId }) {
    if (list.error) {
        return <div className="mt-3"><ErrorState message={list.error} onRetry={list.reload} /></div>;
    }

    if (!list.data) {
        return <LoadingState />;
    }

    if (list.data.data.length === 0) {
        return <EmptyState message={list.filters.search ? 'Không tìm thấy hội thoại phù hợp.' : 'Chưa có hội viên nào nhắn tin.'} />;
    }

    return (
        <>
            <ListGroup variant="flush" className="fc-conversations mt-2">
                {list.data.data.map((conversation) => {
                    const { member, last_message: last, unread_count: unread } = conversation;

                    return (
                        <ListGroup.Item key={member.id} as={Link} to={`/admin/messages/${member.id}`} action active={String(member.id) === activeId} className="px-2">
                            <div className="d-flex justify-content-between gap-2">
                                <span className={`text-truncate ${unread ? 'fw-bold' : 'fw-semibold'}`}>{member.name}</span>
                                {unread > 0 && <Badge pill bg="danger" aria-label={`${unread} chưa đọc`}>{unread}</Badge>}
                            </div>
                            <div className="small text-truncate">{last.from_member ? '' : 'Phòng tập: '}{last.body}</div>
                            <div className="small opacity-75">{member.member_code} · {formatDateTime(conversation.last_message_at)}</div>
                        </ListGroup.Item>
                    );
                })}
            </ListGroup>
            {list.data.meta.last_page > 1 && <Pager meta={list.data.meta} noun="hội thoại" onPage={list.goTo} />}
        </>
    );
}

function ThreadHeader({ member }) {
    return (
        <div className="d-flex align-items-center gap-2 border-bottom pb-2 mb-3">
            <Link to="/admin/messages" className="btn btn-sm btn-outline-secondary d-lg-none" aria-label="Về danh sách hội thoại">
                <i className="bi bi-arrow-left" aria-hidden="true" />
            </Link>
            <h2 className="h6 mb-0">
                <Link to={`/admin/members/${member.id}`}>{member.name}</Link> <span className="text-secondary fw-normal">({member.member_code})</span>
            </h2>
        </div>
    );
}
