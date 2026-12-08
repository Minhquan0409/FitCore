import { useState } from 'react';
import { Button } from 'react-bootstrap';
import { Link, useParams } from 'react-router';
import { StatusButton, StatusModal } from '../../components/AccountStatus';
import Card from '../../components/Card';
import Flash from '../../components/Flash';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import useFetch from '../../hooks/useFetch';
import TrainerFormModal from './TrainerFormModal';

export default function TrainerDetail() {
    const { id } = useParams();
    const record = useFetch(`/api/admin/trainers/${encodeURIComponent(id)}`);
    const [flash, setFlash] = useState(null);
    const [editing, setEditing] = useState(false);
    const [toggling, setToggling] = useState(null);

    const back = <p><Link to="/admin/trainers"><i className="bi bi-arrow-left" aria-hidden="true" /> Danh sách huấn luyện viên</Link></p>;

    if (record.error) {
        return <>{back}<ErrorState message={record.error} onRetry={record.reload} /></>;
    }

    if (!record.data) {
        return <LoadingState />;
    }

    const trainer = record.data.data;

    const saved = () => {
        setEditing(false);
        setFlash({ variant: 'success', message: `Đã cập nhật ${trainer.trainer_code}.` });
        record.reload();
    };

    const statusChanged = async (result) => {
        setFlash(result);
        await record.reload();
        setToggling(null);
    };

    const info = [
        ['Mã huấn luyện viên', trainer.trainer_code],
        ['Email', trainer.email],
        ['Số điện thoại', trainer.phone ?? '—'],
        ['Chuyên môn', trainer.specialization ?? '—'],
        ['Kinh nghiệm', `${trainer.experience_years} năm`],
        ['Giới thiệu', trainer.bio ?? '—'],
    ];

    return (
        <>
            {back}
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card
                title={<>{trainer.name} <StatusBadge status={trainer.status} /></>}
                actions={(
                    <div className="text-nowrap">
                        <Button size="sm" variant="outline-secondary" onClick={() => setEditing(true)}>Sửa</Button>
                        <StatusButton className="ms-2" status={trainer.status} email={trainer.email} onClick={() => setToggling(trainer)} />
                    </div>
                )}
            >
                <dl className="mb-0">
                    {info.map(([label, value]) => (
                        <div className="row g-0 mb-1" key={label}>
                            <dt className="col-sm-3 text-secondary fw-normal">{label}</dt>
                            <dd className="col-sm-9 mb-1 text-break fc-pre-line">{value}</dd>
                        </div>
                    ))}
                </dl>
            </Card>

            <Card title="Hội viên đang phụ trách">
                <p>{trainer.members_count} hội viên.</p>
                <Link to={`/admin/members?trainer=${trainer.id}`} className="btn btn-primary">Xem danh sách hội viên</Link>
            </Card>

            {editing && <TrainerFormModal trainer={trainer} onSaved={saved} onClose={() => setEditing(false)} />}

            <StatusModal target={toggling} onDone={statusChanged} onClose={() => setToggling(null)} />
        </>
    );
}
