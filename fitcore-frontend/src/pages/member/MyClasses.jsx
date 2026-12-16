import { useState } from 'react';
import { Button, Col, Form, Nav, Row } from 'react-bootstrap';
import { http, parseError } from '../../api/client';
import Card from '../../components/Card';
import ConfirmModal from '../../components/ConfirmModal';
import DataTable from '../../components/DataTable';
import FilterSelect from '../../components/FilterSelect';
import Flash from '../../components/Flash';
import Pager from '../../components/Pager';
import { EmptyState, ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import TodayBadge from '../../components/TodayBadge';
import TodaySessions from '../../components/TodaySessions';
import useFetch from '../../hooks/useFetch';
import usePagedList from '../../hooks/usePagedList';
import { formatDateTime, formatSessionTime } from '../../lib/format';

/** Hội viên xem lịch buổi học, đặt chỗ và hủy chỗ của chính mình. */
export default function MyClasses() {
    const [tab, setTab] = useState('schedule');
    const [flash, setFlash] = useState(null);
    const [busy, setBusy] = useState(null);
    const [cancelling, setCancelling] = useState(null);
    // Đổi khóa để khung "hôm nay" tải lại sau khi đặt hoặc hủy chỗ.
    const [version, setVersion] = useState(0);
    const meta = useFetch('/api/meta');
    const schedule = usePagedList('/api/my/class-sessions', { gym_class_id: '', from: '' });
    const [scope, setScope] = useState('upcoming');
    const bookings = usePagedList('/api/my/class-bookings', { scope: 'upcoming' });

    const refresh = () => {
        schedule.reload();
        bookings.reload();
        setVersion((current) => current + 1);
    };

    const book = async (session) => {
        setBusy(session.id);
        setFlash(null);

        try {
            await http.post(`/api/my/class-sessions/${session.id}/bookings`);
            setFlash({ variant: 'success', message: `Đã đặt chỗ ${session.gym_class.name} ${formatSessionTime(session.starts_at, session.ends_at)}.` });
            refresh();
        } catch (error) {
            const { message, fields } = parseError(error);
            setFlash({ variant: 'danger', message: fields.session ?? message });
        } finally {
            setBusy(null);
        }
    };

    const cancel = async () => {
        try {
            await http.post(`/api/my/class-bookings/${cancelling.id}/cancel`);
            setFlash({ variant: 'success', message: 'Đã hủy chỗ.' });
            refresh();
        } catch (error) {
            const { message, fields } = parseError(error);
            setFlash({ variant: 'danger', message: fields.booking ?? message });
        }

        setCancelling(null);
    };

    const changeScope = (value) => {
        setScope(value);
        bookings.filter('scope', value);
    };

    const renderSchedule = (session) => {
        const when = formatSessionTime(session.starts_at, session.ends_at);

        return (
            <article className="fc-event" key={session.id}>
                <div>
                    <h3 className="h5 text-uppercase fw-bold">{session.gym_class.name}</h3>
                    <p className="mb-1"><i className="bi bi-calendar-event me-2" aria-hidden="true" />{when}<TodayBadge at={session.starts_at} /></p>
                    <p className="mb-0 text-secondary"><i className="bi bi-person me-2" aria-hidden="true" />{session.trainer.name}</p>
                </div>
                <div>
                    <p className="mb-1"><i className="bi bi-geo-alt me-2" aria-hidden="true" />{session.room ?? 'Chưa xếp phòng'}</p>
                    <p className="mb-0 text-secondary">Còn {Math.max(0, session.capacity - session.booked_count)}/{session.capacity} chỗ</p>
                </div>
                <div className="text-md-end">
                    {session.can_book && (
                        <Button disabled={busy === session.id} onClick={() => book(session)} aria-label={`Đặt chỗ ${session.gym_class.name} ${when}`}>Đặt chỗ</Button>
                    )}
                    {!session.can_book && session.my_booking_id && <span className="badge text-bg-success">Đã đặt</span>}
                    {!session.can_book && !session.my_booking_id && <span className="small text-secondary">{session.unavailable_reason}</span>}
                </div>
            </article>
        );
    };

    const renderBooking = (booking) => (
        <tr key={booking.id}>
            <td className="text-nowrap">{formatSessionTime(booking.session.starts_at, booking.session.ends_at)}<TodayBadge at={booking.session.starts_at} /></td>
            <td className="text-nowrap">{booking.session.gym_class}</td>
            <td className="text-nowrap">{booking.session.trainer}</td>
            <td className="text-nowrap">{booking.session.room ?? '—'}</td>
            <td>
                <StatusBadge status={booking.session.status.value === 'cancelled' ? booking.session.status : booking.status} />
            </td>
            <td className="text-end">
                {booking.can_cancel && (
                    <Button size="sm" variant="outline-danger" onClick={() => setCancelling(booking)} aria-label={`Hủy chỗ ${booking.session.gym_class} ${formatSessionTime(booking.session.starts_at, booking.session.ends_at)}`}>Hủy chỗ</Button>
                )}
                {!booking.can_cancel && booking.status.value === 'booked' && scope === 'upcoming' && (
                    <span className="small text-secondary">Đã quá hạn hủy ({formatDateTime(booking.session.cancel_deadline)})</span>
                )}
            </td>
        </tr>
    );

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <TodaySessions key={version} />

            <Nav variant="pills" className="mb-3 gap-1" activeKey={tab} onSelect={setTab}>
                <Nav.Item><Nav.Link eventKey="schedule">Lịch lớp</Nav.Link></Nav.Item>
                <Nav.Item><Nav.Link eventKey="bookings">Chỗ của tôi</Nav.Link></Nav.Item>
            </Nav>

            {tab === 'schedule' && (
                <Card title="Lịch buổi học sắp tới">
                    <p className="small text-secondary">Cần có gói đúng bộ môn còn hiệu lực vào ngày học. Hủy chỗ được trước giờ học ít nhất 2 giờ.</p>
                    <Row className="g-2 mb-3">
                        <Col sm={6} md={4}>
                            <FilterSelect label="Lọc theo bộ môn" allLabel="Mọi bộ môn" value={schedule.filters.gym_class_id} options={meta.data?.gym_classes} onChange={(value) => schedule.filter('gym_class_id', value)} />
                        </Col>
                        <Col sm={6} md={3}>
                            <Form.Control type="date" aria-label="Từ ngày" value={schedule.filters.from} onChange={(event) => schedule.filter('from', event.target.value)} />
                        </Col>
                    </Row>
                    {(schedule.error ?? meta.error) && <ErrorState message={schedule.error ?? meta.error} onRetry={() => { schedule.reload(); meta.reload(); }} />}
                    {!schedule.error && !schedule.data && <LoadingState />}
                    {!schedule.error && schedule.data && (
                        <>
                            {schedule.data.data.length === 0
                                ? <EmptyState message="Chưa có buổi học nào sắp tới." />
                                : schedule.data.data.map(renderSchedule)}
                            <Pager meta={schedule.data.meta} noun="buổi học" onPage={schedule.goTo} />
                        </>
                    )}
                </Card>
            )}

            {tab === 'bookings' && (
                <Card title="Chỗ đã đặt của tôi">
                    <Nav variant="tabs" className="mb-3" activeKey={scope} onSelect={changeScope}>
                        <Nav.Item><Nav.Link eventKey="upcoming">Sắp tới</Nav.Link></Nav.Item>
                        <Nav.Item><Nav.Link eventKey="history">Lịch sử</Nav.Link></Nav.Item>
                    </Nav>
                    {bookings.error && <ErrorState message={bookings.error} onRetry={bookings.reload} />}
                    {!bookings.error && !bookings.data && <LoadingState />}
                    {!bookings.error && bookings.data && (
                        <>
                            <DataTable
                                headers={['Thời gian', 'Bộ môn', 'Huấn luyện viên', 'Phòng', 'Trạng thái', 'Thao tác']}
                                rows={bookings.data.data}
                                emptyMessage={scope === 'upcoming' ? 'Bạn chưa đặt chỗ buổi học nào sắp tới.' : 'Chưa có lịch sử đặt chỗ.'}
                                renderRow={renderBooking}
                            />
                            <Pager meta={bookings.data.meta} noun="lượt đặt" onPage={bookings.goTo} />
                        </>
                    )}
                </Card>
            )}

            <ConfirmModal show={cancelling !== null} title="Hủy chỗ" confirmLabel="Hủy chỗ" onConfirm={cancel} onClose={() => setCancelling(null)}>
                Hủy chỗ {cancelling?.session.gym_class} lúc {cancelling && formatSessionTime(cancelling.session.starts_at, cancelling.session.ends_at)}?
            </ConfirmModal>
        </>
    );
}
