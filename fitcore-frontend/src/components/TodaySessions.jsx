import { useState } from 'react';
import { Badge, Button } from 'react-bootstrap';
import { useAuth } from '../auth/AuthContext';
import useFetch from '../hooks/useFetch';
import { formatDate, formatTimeRange } from '../lib/format';
import ClassBookingsModal from './ClassBookingsModal';
import { EmptyState, ErrorState, LoadingState } from './States';

const emptyMessages = {
    admin: 'Hôm nay không có buổi học nào.',
    trainer: 'Hôm nay bạn không có lịch dạy.',
    member: 'Hôm nay bạn chưa đặt chỗ buổi học nào.',
};

const phases = {
    cancelled: { label: 'Đã hủy', color: 'secondary', className: 'is-done' },
    done: { label: 'Đã kết thúc', color: 'secondary', className: 'is-done' },
    live: { label: 'Đang diễn ra', color: 'success', className: 'is-live' },
    next: { label: 'Sắp diễn ra', color: 'warning', className: '' },
};

/** Giai đoạn của buổi tại thời điểm hiển thị. */
const phaseOf = (session) => {
    if (session.status.value === 'cancelled') {
        return phases.cancelled;
    }

    const now = Date.now();

    if (now >= Date.parse(session.ends_at)) {
        return phases.done;
    }

    return now >= Date.parse(session.starts_at) ? phases.live : phases.next;
};

/**
 * Buổi tập hôm nay của người đang đăng nhập (mọi vai trò); phạm vi dữ liệu do API quyết định.
 * Admin và huấn luyện viên mở được danh sách đặt chỗ ngay tại đây.
 */
export default function TodaySessions() {
    const { user } = useAuth();
    const role = user.role.value;
    const today = useFetch('/api/class-sessions/today');
    const [viewing, setViewing] = useState(null);
    const sessions = today.data?.data;

    return (
        <>
            <section className="card fc-today mb-4" aria-label="Buổi tập hôm nay">
                <div className="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                    <h2 className="h6 mb-0">Buổi tập hôm nay{today.data && ` · ${formatDate(today.data.date)}`}</h2>
                    {sessions?.length > 0 && <Badge bg="dark">{sessions.length} buổi</Badge>}
                </div>
                <div className="card-body">
                    {today.error && <ErrorState message={today.error} onRetry={today.reload} />}
                    {!today.error && !sessions && <LoadingState />}
                    {!today.error && sessions?.length === 0 && <EmptyState message={emptyMessages[role]} />}
                    {!today.error && sessions?.map((session) => {
                        const phase = phaseOf(session);
                        const time = formatTimeRange(session.starts_at, session.ends_at);

                        return (
                            <div className={`fc-today-item ${phase.className}`} key={session.id}>
                                <div className="fc-today-time">{time}</div>
                                <div className="fc-today-info">
                                    <div className="fw-bold">{session.gym_class.name}</div>
                                    <div className="small text-secondary">
                                        {session.room ?? 'Chưa xếp phòng'}
                                        {role !== 'trainer' && ` · ${session.trainer.name}`}
                                        {role !== 'member' && ` · ${session.booked_count}/${session.capacity} chỗ đã đặt`}
                                    </div>
                                </div>
                                <Badge bg={phase.color} text={phase.color === 'warning' ? 'dark' : undefined}>{phase.label}</Badge>
                                {role !== 'member' && (
                                    <Button size="sm" variant="outline-primary" onClick={() => setViewing(session)} aria-label={`Danh sách đặt chỗ hôm nay ${session.gym_class.name} ${time}`}>
                                        Danh sách đặt chỗ
                                    </Button>
                                )}
                            </div>
                        );
                    })}
                </div>
            </section>

            {viewing && (
                <ClassBookingsModal session={viewing} canCancel={role === 'admin'} onChanged={today.reload} onClose={() => setViewing(null)} />
            )}
        </>
    );
}
