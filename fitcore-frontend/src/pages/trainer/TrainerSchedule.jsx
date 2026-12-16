import { useState } from 'react';
import { Button, Col, Form, Row } from 'react-bootstrap';
import Card from '../../components/Card';
import ClassBookingsModal from '../../components/ClassBookingsModal';
import DataTable from '../../components/DataTable';
import Pager from '../../components/Pager';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import TodayBadge from '../../components/TodayBadge';
import TodaySessions from '../../components/TodaySessions';
import usePagedList from '../../hooks/usePagedList';
import { formatSessionTime } from '../../lib/format';

/** Lịch buổi học do chính huấn luyện viên phụ trách, kèm danh sách đặt chỗ (chỉ xem). */
export default function TrainerSchedule() {
    const list = usePagedList('/api/trainer/class-sessions', { from: '', to: '' });
    const [viewing, setViewing] = useState(null);
    const dateFilter = (name, label) => (
        <Form.Control type="date" aria-label={label} value={list.filters[name]} onChange={(event) => list.filter(name, event.target.value)} />
    );

    return (
        <>
        <TodaySessions />
        <Card title="Lịch dạy của tôi">
            <Row className="g-2 mb-3">
                <Col sm={6} md={3}>{dateFilter('from', 'Từ ngày')}</Col>
                <Col sm={6} md={3}>{dateFilter('to', 'Đến ngày')}</Col>
            </Row>

            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    <DataTable
                        headers={['Thời gian', 'Bộ môn', 'Phòng', 'Chỗ đã đặt', 'Trạng thái', 'Thao tác']}
                        rows={list.data.data}
                        emptyMessage="Bạn chưa có buổi học nào trong khoảng này."
                        renderRow={(session) => (
                            <tr key={session.id}>
                                <td className="text-nowrap">{formatSessionTime(session.starts_at, session.ends_at)}<TodayBadge at={session.starts_at} /></td>
                                <td className="text-nowrap">{session.gym_class.name}</td>
                                <td className="text-nowrap">{session.room ?? '—'}</td>
                                <td className="text-nowrap">{session.booked_count}/{session.capacity}</td>
                                <td><StatusBadge status={session.status} /></td>
                                <td className="text-end">
                                    <Button size="sm" variant="outline-primary" onClick={() => setViewing(session)} aria-label={`Danh sách đặt chỗ ${session.gym_class.name} ${formatSessionTime(session.starts_at, session.ends_at)}`}>Danh sách đặt chỗ</Button>
                                </td>
                            </tr>
                        )}
                    />
                    <Pager meta={list.data.meta} noun="buổi học" onPage={list.goTo} />
                </>
            )}

            {viewing && <ClassBookingsModal session={viewing} onClose={() => setViewing(null)} />}
        </Card>
        </>
    );
}
