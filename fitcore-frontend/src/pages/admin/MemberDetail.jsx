import { useState } from 'react';
import { Button, Col, Form, Row } from 'react-bootstrap';
import { Link, useParams } from 'react-router';
import { http, parseError } from '../../api/client';
import { StatusButton, StatusModal } from '../../components/AccountStatus';
import Card from '../../components/Card';
import ConfirmModal from '../../components/ConfirmModal';
import DataTable from '../../components/DataTable';
import Flash from '../../components/Flash';
import PtSessions from '../../components/PtSessions';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import SubmitButton from '../../components/SubmitButton';
import useFetch from '../../hooks/useFetch';
import { formatDate, formatDateTime } from '../../lib/format';
import MemberAttendances from './MemberAttendances';
import MemberFormModal from './MemberFormModal';
import { END_ASSIGNMENT_NOTE } from './Members';
import MemberSubscriptions from './MemberSubscriptions';

export default function MemberDetail() {
    const { id } = useParams();
    const record = useFetch(`/api/admin/members/${encodeURIComponent(id)}`);
    const meta = useFetch('/api/meta');
    const trainers = useFetch('/api/admin/trainers/options');
    const [flash, setFlash] = useState(null);
    const [editing, setEditing] = useState(false);
    const [toggling, setToggling] = useState(null);
    const [ending, setEnding] = useState(false);

    const back = <p><Link to="/admin/members"><i className="bi bi-arrow-left" aria-hidden="true" /> Danh sách hội viên</Link></p>;
    const error = record.error ?? meta.error ?? trainers.error;

    if (error) {
        const retry = () => {
            record.reload();
            meta.reload();
            trainers.reload();
        };

        return <>{back}<ErrorState message={error} onRetry={retry} /></>;
    }

    if (!record.data) {
        return <LoadingState />;
    }

    const member = record.data.data;

    const saved = () => {
        setEditing(false);
        setFlash({ variant: 'success', message: `Đã cập nhật ${member.member_code}.` });
        record.reload();
    };

    const statusChanged = async (result) => {
        setFlash(result);
        await record.reload();
        setToggling(null);
    };

    const endAssignment = async () => {
        try {
            const { data } = await http.delete(`/api/admin/members/${member.id}/trainer`);
            record.setData(data);
            setFlash({ variant: 'success', message: 'Đã kết thúc phân công.' });
        } catch (failure) {
            const { message, fields } = parseError(failure);
            setFlash({ variant: 'danger', message: fields.trainer_id ?? message });
            await record.reload();
        }

        setEnding(false);
    };

    const assigned = (data) => {
        record.setData(data);
        setFlash({ variant: 'success', message: `Đã phân công ${data.data.trainer.name}.` });
    };

    const info = [
        ['Mã hội viên', member.member_code],
        ['Email', member.email],
        ['Số điện thoại', member.phone ?? '—'],
        ['Giới tính', member.gender?.label ?? '—'],
        ['Ngày sinh', formatDate(member.date_of_birth)],
        ['Địa chỉ', member.address ?? '—'],
        ['Liên hệ khẩn cấp', member.emergency_contact ?? '—'],
        ['Ngày tham gia', formatDate(member.joined_at)],
    ];

    return (
        <>
            {back}
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Row>
                <Col lg={7}>
                    <Card
                        title={<>{member.name} <StatusBadge status={member.status} /></>}
                        actions={(
                            <div className="text-nowrap">
                                <Link className="btn btn-sm btn-outline-primary me-2" to={`/admin/members/${member.id}/care`}>Kế hoạch và tiến độ</Link>
                                <Link className="btn btn-sm btn-outline-primary me-2" to={`/admin/messages/${member.id}`}>Nhắn tin</Link>
                                <Button size="sm" variant="outline-secondary" onClick={() => setEditing(true)}>Sửa</Button>
                                <StatusButton className="ms-2" status={member.status} email={member.email} onClick={() => setToggling(member)} />
                            </div>
                        )}
                    >
                        <dl className="mb-0">
                            {info.map(([label, value]) => (
                                <div className="row g-0 mb-1" key={label}>
                                    <dt className="col-sm-4 text-secondary fw-normal">{label}</dt>
                                    <dd className="col-sm-8 mb-1 text-break">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    </Card>
                </Col>
                <Col lg={5}>
                    <Card title="Huấn luyện viên phụ trách">
                        <p>
                            {member.trainer
                                ? <Link to={`/admin/trainers/${member.trainer.id}`}>{member.trainer.name} ({member.trainer.trainer_code})</Link>
                                : <span className="text-secondary">Chưa phân công.</span>}
                        </p>
                        {member.status.value === 'active' ? (
                            <AssignForm key={member.trainer?.id ?? 'none'} member={member} trainers={trainers.data?.data ?? []} onAssigned={assigned} />
                        ) : (
                            <p className="small text-secondary mb-0">Mở khóa hội viên trước khi phân công.</p>
                        )}
                        {member.trainer && (
                            <Button size="sm" variant="outline-danger" className="mt-2" onClick={() => setEnding(true)}>Kết thúc phân công</Button>
                        )}
                    </Card>
                </Col>
            </Row>

            <MemberSubscriptions key={`${member.id}-${member.status.value}`} member={member} methods={meta.data?.manual_payment_methods} onFlash={setFlash} />

            <PtSessions
                key={`pt-${member.id}`}
                url={`/api/admin/members/${member.id}/pt-sessions`}
                recordUrl={`/api/admin/members/${member.id}/pt-sessions`}
                version={flash}
                onFlash={setFlash}
            />

            <MemberAttendances key={member.id} memberId={member.id} onFlash={setFlash} />

            <Card title="Lịch sử phân công">
                <DataTable
                    headers={['Huấn luyện viên', 'Bắt đầu', 'Kết thúc', 'Người phân công']}
                    rows={member.assignments}
                    emptyMessage="Chưa có lần phân công nào."
                    renderRow={(assignment) => (
                        <tr key={assignment.id}>
                            <td className="text-nowrap">{assignment.trainer_name} ({assignment.trainer_code})</td>
                            <td className="text-nowrap">{formatDateTime(assignment.started_at)}</td>
                            <td className="text-nowrap">{assignment.ended_at ? formatDateTime(assignment.ended_at) : 'Đang phụ trách'}</td>
                            <td>{assignment.assigned_by}</td>
                        </tr>
                    )}
                />
            </Card>

            {editing && <MemberFormModal member={member} genders={meta.data?.genders} onSaved={saved} onClose={() => setEditing(false)} />}

            <StatusModal target={toggling} note={END_ASSIGNMENT_NOTE} onDone={statusChanged} onClose={() => setToggling(null)} />

            <ConfirmModal show={ending} title="Kết thúc phân công" onConfirm={endAssignment} onClose={() => setEnding(false)}>
                {member.trainer?.name} sẽ không còn phụ trách {member.name}. Lịch sử phân công vẫn được giữ.
            </ConfirmModal>
        </>
    );
}

function AssignForm({ member, trainers, onAssigned }) {
    const [trainerId, setTrainerId] = useState('');
    const [error, setError] = useState(null);
    const [loading, setLoading] = useState(false);
    const choices = trainers.filter((trainer) => trainer.id !== member.trainer?.id);

    const submit = async (event) => {
        event.preventDefault();
        setLoading(true);
        setError(null);

        try {
            const { data } = await http.post(`/api/admin/members/${member.id}/trainer`, { trainer_id: trainerId });
            onAssigned(data);
        } catch (failure) {
            const { message, fields } = parseError(failure);
            setError(fields.trainer_id ?? message);
        }

        setLoading(false);
    };

    if (choices.length === 0) {
        return <p className="small text-secondary mb-0">Không có huấn luyện viên khác đang hoạt động.</p>;
    }

    return (
        <form onSubmit={submit} noValidate>
            <Form.Group controlId="trainer_id" className="mb-2">
                <Form.Label>{member.trainer ? 'Chuyển sang' : 'Chọn huấn luyện viên'}</Form.Label>
                <Form.Select value={trainerId} isInvalid={Boolean(error)} onChange={(event) => setTrainerId(event.target.value)}>
                    <option value="">Chọn huấn luyện viên</option>
                    {choices.map((trainer) => <option key={trainer.id} value={trainer.id}>{trainer.name} ({trainer.trainer_code})</option>)}
                </Form.Select>
                {error && <Form.Control.Feedback type="invalid">{error}</Form.Control.Feedback>}
            </Form.Group>
            <SubmitButton size="sm" loading={loading}>{member.trainer ? 'Chuyển huấn luyện viên' : 'Phân công'}</SubmitButton>
        </form>
    );
}
