import { useState } from 'react';
import { Button, Col, Form, Row } from 'react-bootstrap';
import { http } from '../../api/client';
import Card from '../../components/Card';
import ClassBookingsModal from '../../components/ClassBookingsModal';
import DataTable from '../../components/DataTable';
import FilterSelect from '../../components/FilterSelect';
import Flash from '../../components/Flash';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import Pager from '../../components/Pager';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import TodayBadge from '../../components/TodayBadge';
import TodaySessions from '../../components/TodaySessions';
import useFetch from '../../hooks/useFetch';
import usePagedList from '../../hooks/usePagedList';
import { formatSessionTime } from '../../lib/format';
import ClassSessionFormModal from './ClassSessionFormModal';

/** Lịch buổi học: Admin tạo, sửa, hủy buổi và xem, hủy chỗ đã đặt. */
export default function ClassSessions() {
    const list = usePagedList('/api/admin/class-sessions', { from: '', to: '', gym_class_id: '', trainer_id: '', status: '' });
    const meta = useFetch('/api/meta');
    const classes = useFetch('/api/admin/gym-classes/options');
    const trainers = useFetch('/api/admin/trainers/options');
    const [flash, setFlash] = useState(null);
    // undefined: đóng; null: thêm mới; object: đang sửa.
    const [editing, setEditing] = useState(undefined);
    const [cancelling, setCancelling] = useState(null);
    const [viewing, setViewing] = useState(null);
    const [marking, setMarking] = useState(null);
    // Đổi khóa để khung "hôm nay" tải lại sau khi lịch hoặc chỗ đặt thay đổi.
    const [version, setVersion] = useState(0);
    const reload = () => {
        list.reload();
        setVersion((current) => current + 1);
    };

    const saved = (session) => {
        setFlash({ variant: 'success', message: editing ? 'Đã cập nhật buổi học.' : `Đã thêm buổi ${session.gym_class.name}.` });
        setEditing(undefined);
        reload();
    };

    const cancelSession = async ({ reason }) => {
        await http.post(`/api/admin/class-sessions/${cancelling.id}/cancel`, { reason });
        setFlash({ variant: 'success', message: 'Đã hủy buổi học. Hội viên đã đặt chỗ được thông báo.' });
        setCancelling(null);
        reload();
    };

    const markPay = async (values) => {
        await http.patch(`/api/admin/class-sessions/${marking.id}/pay`, values);
        setFlash({ variant: 'success', message: 'Đã lưu chấm buổi dạy.' });
        setMarking(null);
        reload();
    };

    const error = list.error ?? meta.error ?? classes.error ?? trainers.error;
    const retry = () => { list.reload(); meta.reload(); classes.reload(); trainers.reload(); };
    const dateFilter = (name, label) => (
        <Form.Control type="date" aria-label={label} value={list.filters[name]} onChange={(event) => list.filter(name, event.target.value)} />
    );

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <TodaySessions key={version} />

            <Card title="Lịch buổi học" actions={<Button size="sm" onClick={() => setEditing(null)}>Thêm buổi học</Button>}>
                <Row className="g-2 mb-3">
                    <Col sm={6} lg={2}>{dateFilter('from', 'Từ ngày')}</Col>
                    <Col sm={6} lg={2}>{dateFilter('to', 'Đến ngày')}</Col>
                    <Col sm={4} lg={3}>
                        <FilterSelect label="Lọc theo bộ môn" allLabel="Mọi bộ môn" value={list.filters.gym_class_id} options={classes.data?.data.map((item) => ({ value: item.id, label: item.name }))} onChange={(value) => list.filter('gym_class_id', value)} />
                    </Col>
                    <Col sm={4} lg={3}>
                        <FilterSelect label="Lọc theo huấn luyện viên" allLabel="Mọi huấn luyện viên" value={list.filters.trainer_id} options={trainers.data?.data.map((item) => ({ value: item.id, label: item.name }))} onChange={(value) => list.filter('trainer_id', value)} />
                    </Col>
                    <Col sm={4} lg={2}>
                        <FilterSelect label="Lọc theo trạng thái" allLabel="Mọi trạng thái" value={list.filters.status} options={meta.data?.class_session_statuses} onChange={(value) => list.filter('status', value)} />
                    </Col>
                </Row>

                {error && <ErrorState message={error} onRetry={retry} />}
                {!error && !list.data && <LoadingState />}
                {!error && list.data && (
                    <>
                        <DataTable
                            headers={['Thời gian', 'Bộ môn', 'Huấn luyện viên', 'Phòng', 'Chỗ đã đặt', 'Trạng thái', 'Thao tác']}
                            rows={list.data.data}
                            emptyMessage="Không có buổi học phù hợp."
                            renderRow={(session) => (
                                <tr key={session.id}>
                                    <td className="text-nowrap">{formatSessionTime(session.starts_at, session.ends_at)}<TodayBadge at={session.starts_at} /></td>
                                    <td className="text-nowrap">{session.gym_class.name}</td>
                                    <td className="text-nowrap">{session.trainer.name}</td>
                                    <td className="text-nowrap">{session.room ?? '—'}</td>
                                    <td className="text-nowrap">{session.booked_count}/{session.capacity}</td>
                                    <td>
                                        <StatusBadge status={session.status} />
                                        {session.pay?.trainer_late && <div className="small text-danger">HLV đến muộn</div>}
                                        {session.pay?.excluded_reason && <div className="small text-danger">Không tính lương</div>}
                                    </td>
                                    <td className="text-end text-nowrap">
                                        <Button size="sm" variant="outline-primary" onClick={() => setViewing(session)} aria-label={`Đặt chỗ ${session.gym_class.name} ${formatSessionTime(session.starts_at, session.ends_at)}`}>Đặt chỗ</Button>
                                        {session.pay?.markable && (
                                            <Button size="sm" className="ms-2" variant="outline-secondary" onClick={() => setMarking(session)} aria-label={`Chấm dạy ${session.gym_class.name} ${formatSessionTime(session.starts_at, session.ends_at)}`}>Chấm dạy</Button>
                                        )}
                                        {session.open && (
                                            <>
                                                <Button size="sm" className="ms-2" variant="outline-secondary" onClick={() => setEditing(session)} aria-label={`Sửa buổi ${session.gym_class.name} ${formatSessionTime(session.starts_at, session.ends_at)}`}>Sửa</Button>
                                                <Button size="sm" className="ms-2" variant="outline-danger" onClick={() => setCancelling(session)} aria-label={`Hủy buổi ${session.gym_class.name} ${formatSessionTime(session.starts_at, session.ends_at)}`}>Hủy buổi</Button>
                                            </>
                                        )}
                                    </td>
                                </tr>
                            )}
                        />
                        <Pager meta={list.data.meta} noun="buổi học" onPage={list.goTo} />
                    </>
                )}
            </Card>

            {editing !== undefined && <ClassSessionFormModal session={editing} onSaved={saved} onClose={() => setEditing(undefined)} />}

            {cancelling && (
                <FormModal title="Hủy buổi học" submitLabel="Hủy buổi" initial={{ reason: '' }} onSubmit={cancelSession} onClose={() => setCancelling(null)}>
                    {({ values, change, errors }) => (
                        <>
                            <p>
                                Hủy buổi {cancelling.gym_class.name} ({formatSessionTime(cancelling.starts_at, cancelling.ends_at)})?
                                {cancelling.booked_count > 0 && ` ${cancelling.booked_count} hội viên đã đặt chỗ sẽ bị hủy chỗ và nhận thông báo kèm lý do.`}
                            </p>
                            <FormField name="reason" label="Lý do" value={values.reason} onChange={change} error={errors.reason} maxLength={255} />
                        </>
                    )}
                </FormModal>
            )}

            {marking && (
                <FormModal
                    title="Chấm buổi dạy"
                    initial={{ trainer_late: marking.pay.trainer_late, pay_excluded_reason: marking.pay.excluded_reason ?? '' }}
                    onSubmit={markPay}
                    onClose={() => setMarking(null)}
                >
                    {({ values, change, errors, setValues }) => (
                        <>
                            <p>{marking.gym_class.name} ({formatSessionTime(marking.starts_at, marking.ends_at)}) · {marking.trainer.name}</p>
                            <Form.Check
                                className="mb-3"
                                id="trainer_late"
                                label="Huấn luyện viên vào lớp muộn quá 5 phút (mất thưởng đúng giờ)"
                                checked={values.trainer_late}
                                onChange={(event) => setValues((current) => ({ ...current, trainer_late: event.target.checked }))}
                            />
                            <FormField name="pay_excluded_reason" label="Lý do không tính lương (để trống nếu buổi có dạy)" value={values.pay_excluded_reason} onChange={change} error={errors.pay_excluded_reason} maxLength={255} />
                        </>
                    )}
                </FormModal>
            )}

            {viewing && <ClassBookingsModal session={viewing} canCancel onChanged={reload} onClose={() => setViewing(null)} />}
        </>
    );
}
