import { useState } from 'react';
import { Alert, Badge, Button, Col, Form, Row } from 'react-bootstrap';
import { Link } from 'react-router';
import { http, parseError } from '../../api/client';
import { useAuth } from '../../auth/AuthContext';
import Card from '../../components/Card';
import ConfirmModal from '../../components/ConfirmModal';
import DataTable from '../../components/DataTable';
import FilterSelect from '../../components/FilterSelect';
import Flash from '../../components/Flash';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import Pager from '../../components/Pager';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import TodayBadge from '../../components/TodayBadge';
import useFetch from '../../hooks/useFetch';
import usePagedList from '../../hooks/usePagedList';
import { formatDate, formatSessionTime, todayIso } from '../../lib/format';

const CONFIRMATIONS = {
    complete: {
        title: 'Xác nhận hoàn thành',
        label: 'Hoàn thành',
        text: 'Trừ một buổi PT của hội viên.',
        done: 'Đã hoàn thành buổi tập và trừ một buổi PT.',
    },
    absent: {
        title: 'Ghi nhận vắng mặt',
        label: 'Ghi vắng',
        text: 'Hội viên không bị trừ buổi.',
        done: 'Đã ghi vắng mặt. Hội viên không bị trừ buổi.',
    },
};

/** Lịch hẹn PT của Admin và huấn luyện viên. Chỉ "Hoàn thành" mới trừ buổi. */
export default function PtSchedule() {
    const { user } = useAuth();
    const admin = user.role.value === 'admin';
    const list = usePagedList('/api/staff/pt-appointments', { from: todayIso(), to: '', status: '', trainer_id: '', overdue: '' });
    const members = usePagedList('/api/staff/pt-members', {});
    const meta = useFetch('/api/meta');
    const [flash, setFlash] = useState(null);
    // { action: 'complete' | 'absent', appointment }
    const [confirming, setConfirming] = useState(null);
    const [cancelling, setCancelling] = useState(null);
    const [scheduling, setScheduling] = useState(null);

    const succeeded = (message) => {
        setFlash({ variant: 'success', message });
        setConfirming(null);
        setCancelling(null);
        setScheduling(null);
        list.reload();
        members.reload();
    };

    const confirm = async () => {
        const { action, appointment } = confirming;

        try {
            await http.post(`/api/staff/pt-appointments/${appointment.id}/${action}`);
            succeeded(CONFIRMATIONS[action].done);
        } catch (error) {
            const { message, fields } = parseError(error);
            setFlash({ variant: 'danger', message: Object.values(fields)[0] ?? message });
            setConfirming(null);
            list.reload();
        }
    };

    const cancel = async (values) => {
        await http.post(`/api/staff/pt-appointments/${cancelling.id}/cancel`, values);
        succeeded('Đã hủy lịch. Hội viên không bị trừ buổi và được thông báo.');
    };

    const memberLink = (member) => (admin ? `/admin/members/${member.id}/care?tab=pt` : `/trainer/members/${member.id}?tab=pt`);
    const describe = (appointment) => `${appointment.member.name} ${formatSessionTime(appointment.starts_at, appointment.ends_at)}`;
    const dateFilter = (name, label) => (
        <Form.Control type="date" aria-label={label} value={list.filters[name]} disabled={Boolean(list.filters.overdue)} onChange={(event) => list.filter(name, event.target.value)} />
    );
    const overdue = list.data?.overdue_count ?? 0;

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card title="Lịch hẹn PT">
                {(overdue > 0 || list.filters.overdue) && (
                    <Alert variant="warning" className="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <span>{overdue} buổi đã qua giờ mà chưa xác nhận.</span>
                        <Button size="sm" variant="outline-dark" onClick={() => list.filter('overdue', list.filters.overdue ? '' : 1)}>
                            {list.filters.overdue ? 'Quay lại lịch' : 'Xem các buổi này'}
                        </Button>
                    </Alert>
                )}

                <Row className="g-2 mb-3">
                    <Col sm={6} lg={3}>{dateFilter('from', 'Từ ngày')}</Col>
                    <Col sm={6} lg={3}>{dateFilter('to', 'Đến ngày')}</Col>
                    <Col sm={6} lg={3}>
                        <FilterSelect label="Lọc theo trạng thái" allLabel="Mọi trạng thái" value={list.filters.status} options={meta.data?.pt_appointment_statuses} onChange={(value) => list.filter('status', value)} />
                    </Col>
                    {admin && <Col sm={6} lg={3}><TrainerFilter value={list.filters.trainer_id} onChange={(value) => list.filter('trainer_id', value)} /></Col>}
                </Row>

                {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
                {!list.error && !list.data && <LoadingState />}
                {!list.error && list.data && (
                    <>
                        <DataTable
                            headers={['Thời gian', 'Hội viên', 'Huấn luyện viên', 'Trạng thái', 'Thao tác']}
                            rows={list.data.data}
                            emptyMessage="Không có lịch PT phù hợp."
                            renderRow={(appointment) => (
                                <tr key={appointment.id}>
                                    <td className="text-nowrap">{formatSessionTime(appointment.starts_at, appointment.ends_at)}<TodayBadge at={appointment.starts_at} /></td>
                                    <td className="text-nowrap"><Link to={memberLink(appointment.member)}>{appointment.member.name}</Link></td>
                                    <td className="text-nowrap">{appointment.trainer_name}</td>
                                    <td>
                                        <StatusBadge status={appointment.status} />
                                        {appointment.refunded && <div className="small text-secondary">Đã hoàn lại buổi</div>}
                                        {appointment.cancel_reason && <div className="small text-secondary">{appointment.cancel_reason}</div>}
                                        {appointment.note && <div className="small text-secondary">{appointment.note}</div>}
                                    </td>
                                    <td className="text-end text-nowrap">
                                        {appointment.can_confirm && (
                                            <>
                                                <Button size="sm" className="me-2" onClick={() => setConfirming({ action: 'complete', appointment })} aria-label={`Hoàn thành ${describe(appointment)}`}>Hoàn thành</Button>
                                                <Button size="sm" className="me-2" variant="outline-secondary" onClick={() => setConfirming({ action: 'absent', appointment })} aria-label={`Vắng mặt ${describe(appointment)}`}>Vắng mặt</Button>
                                            </>
                                        )}
                                        {appointment.can_cancel && (
                                            <Button size="sm" variant="outline-danger" onClick={() => setCancelling(appointment)} aria-label={`Hủy lịch ${describe(appointment)}`}>Hủy</Button>
                                        )}
                                    </td>
                                </tr>
                            )}
                        />
                        <Pager meta={list.data.meta} noun="lịch hẹn" onPage={list.goTo} />
                    </>
                )}
            </Card>

            <Card title="Hội viên còn buổi PT">
                {members.error && <ErrorState message={members.error} onRetry={members.reload} />}
                {!members.error && !members.data && <LoadingState />}
                {!members.error && members.data && (
                    <>
                        <DataTable
                            headers={['Hội viên', 'Huấn luyện viên', 'Đã dùng', 'Đã hẹn', 'Hết hạn', 'Thao tác']}
                            rows={members.data.data}
                            emptyMessage="Chưa có hội viên nào còn buổi PT."
                            renderRow={(member) => (
                                <tr key={member.id}>
                                    <td className="text-nowrap"><Link to={memberLink(member)}>{member.name}</Link></td>
                                    <td className="text-nowrap">{member.trainer_name ?? 'Chưa phân công'}</td>
                                    <td className="text-nowrap">{member.used}/{member.total}</td>
                                    <td>{member.scheduled}</td>
                                    <td className="text-nowrap">
                                        {formatDate(member.end_date)}
                                        {member.expiring_soon && <Badge bg="warning" text="dark" className="ms-2">Sắp hết hạn</Badge>}
                                    </td>
                                    <td className="text-end">
                                        {member.can_schedule && (
                                            <Button size="sm" variant="outline-primary" className="text-nowrap" onClick={() => setScheduling(member)} aria-label={`Đặt lịch ${member.name}`}>Đặt lịch</Button>
                                        )}
                                    </td>
                                </tr>
                            )}
                        />
                        <Pager meta={members.data.meta} noun="hội viên" onPage={members.goTo} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmModal show title={CONFIRMATIONS[confirming.action].title} confirmLabel={CONFIRMATIONS[confirming.action].label} onConfirm={confirm} onClose={() => setConfirming(null)}>
                    <p className="mb-1">{describe(confirming.appointment)}</p>
                    <p className="mb-0 small text-secondary">{CONFIRMATIONS[confirming.action].text}</p>
                </ConfirmModal>
            )}

            {cancelling && (
                <FormModal title="Hủy lịch PT" submitLabel="Hủy lịch" initial={{ reason: '' }} onSubmit={cancel} onClose={() => setCancelling(null)}>
                    {({ values, change, errors }) => (
                        <>
                            <p>Hủy lịch {describe(cancelling)}? Hội viên không bị trừ buổi.</p>
                            <FormField name="reason" label="Lý do" value={values.reason} onChange={change} error={errors.reason} maxLength={255} />
                            {errors.appointment && <p className="text-danger small mb-0">{errors.appointment}</p>}
                        </>
                    )}
                </FormModal>
            )}

            {scheduling && (
                <ScheduleModal member={scheduling} durations={meta.data?.pt_durations ?? []} onSaved={() => succeeded(`Đã đặt lịch cho ${scheduling.name}.`)} onClose={() => setScheduling(null)} />
            )}
        </>
    );
}

function TrainerFilter({ value, onChange }) {
    const trainers = useFetch('/api/admin/trainers/options');

    return (
        <FilterSelect label="Lọc theo huấn luyện viên" allLabel="Mọi huấn luyện viên" value={value} options={trainers.data?.data.map((item) => ({ value: item.id, label: item.name }))} onChange={onChange} />
    );
}

function ScheduleModal({ member, durations, onSaved, onClose }) {
    const submit = async (values) => {
        await http.post('/api/staff/pt-appointments', { ...values, member_id: member.id });
        onSaved();
    };

    return (
        <FormModal title={`Đặt lịch PT cho ${member.name}`} submitLabel="Đặt lịch" initial={{ starts_at: '', duration_minutes: '60', note: '' }} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    <p className="small text-secondary">
                        Huấn luyện viên: {member.trainer_name}. Còn {member.remaining} buổi, đã hẹn {member.scheduled}.
                    </p>
                    <FormField type="datetime-local" name="starts_at" label="Giờ bắt đầu" value={values.starts_at} onChange={change} error={errors.starts_at} />
                    <FormField as="select" name="duration_minutes" label="Thời lượng" value={values.duration_minutes} onChange={change} error={errors.duration_minutes}>
                        {durations.map((minutes) => <option key={minutes} value={minutes}>{minutes} phút</option>)}
                    </FormField>
                    <FormField name="note" label="Ghi chú (không bắt buộc)" value={values.note} onChange={change} error={errors.note} maxLength={255} />
                    {errors.member_id && <p className="text-danger small mb-0">{errors.member_id}</p>}
                </>
            )}
        </FormModal>
    );
}
