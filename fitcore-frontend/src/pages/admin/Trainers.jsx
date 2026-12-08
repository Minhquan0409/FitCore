import { useState } from 'react';
import { Button, Col, Row } from 'react-bootstrap';
import { Link } from 'react-router';
import { StatusButton, StatusModal } from '../../components/AccountStatus';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import FilterSelect from '../../components/FilterSelect';
import Flash from '../../components/Flash';
import Pager from '../../components/Pager';
import SearchForm from '../../components/SearchForm';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import useFetch from '../../hooks/useFetch';
import usePagedList from '../../hooks/usePagedList';
import TrainerFormModal from './TrainerFormModal';

export default function Trainers() {
    const list = usePagedList('/api/admin/trainers', { search: '', status: '' });
    const meta = useFetch('/api/meta');
    const [flash, setFlash] = useState(null);
    // undefined: đóng; null: thêm mới; object: đang sửa.
    const [editing, setEditing] = useState(undefined);
    const [toggling, setToggling] = useState(null);

    const saved = (trainer) => {
        const isNew = editing === null;
        setEditing(undefined);
        setFlash({ variant: 'success', message: isNew ? `Đã thêm huấn luyện viên ${trainer.trainer_code}.` : `Đã cập nhật ${trainer.trainer_code}.` });
        list.reload();
    };

    const statusChanged = async (result) => {
        setFlash(result);
        await list.reload();
        setToggling(null);
    };

    const renderRow = (trainer) => (
        <tr key={trainer.id}>
            <td className="text-nowrap">{trainer.trainer_code}</td>
            <td className="text-nowrap">{trainer.name}</td>
            <td>
                {trainer.email}
                {trainer.phone && <div className="small text-secondary">{trainer.phone}</div>}
            </td>
            <td>{trainer.specialization ?? '—'}</td>
            <td>
                <Link to={`/admin/members?trainer=${trainer.id}`} aria-label={`${trainer.members_count} hội viên của ${trainer.name}`}>
                    {trainer.members_count}
                </Link>
            </td>
            <td><StatusBadge status={trainer.status} /></td>
            <td className="text-nowrap text-end">
                <Link to={`/admin/trainers/${trainer.id}`} className="btn btn-sm btn-outline-secondary" aria-label={`Xem ${trainer.email}`}>Xem</Link>
                <Button size="sm" variant="outline-secondary" className="ms-2" onClick={() => setEditing(trainer)} aria-label={`Sửa ${trainer.email}`}>Sửa</Button>
                <StatusButton className="ms-2" status={trainer.status} email={trainer.email} onClick={() => setToggling(trainer)} />
            </td>
        </tr>
    );

    const error = list.error ?? meta.error;
    const retry = () => {
        list.reload();
        meta.reload();
    };

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card title="Danh sách huấn luyện viên" actions={<Button size="sm" onClick={() => setEditing(null)}>Thêm huấn luyện viên</Button>}>
                <Row className="g-2 mb-3">
                    <Col md={8}>
                        <SearchForm label="Tìm huấn luyện viên" placeholder="Mã, tên, email, điện thoại hoặc chuyên môn" onSearch={(value) => list.filter('search', value)} />
                    </Col>
                    <Col md={4}>
                        <FilterSelect label="Lọc theo trạng thái" allLabel="Mọi trạng thái" value={list.filters.status} options={meta.data?.account_statuses} onChange={(value) => list.filter('status', value)} />
                    </Col>
                </Row>

                {error && <ErrorState message={error} onRetry={retry} />}
                {!error && !list.data && <LoadingState />}
                {!error && list.data && (
                    <>
                        <DataTable
                            headers={['Mã', 'Họ tên', 'Liên hệ', 'Chuyên môn', 'Hội viên', 'Trạng thái', 'Thao tác']}
                            rows={list.data.data}
                            renderRow={renderRow}
                            emptyMessage="Không có huấn luyện viên phù hợp."
                        />
                        <Pager meta={list.data.meta} noun="huấn luyện viên" onPage={list.goTo} />
                    </>
                )}
            </Card>

            {editing !== undefined && <TrainerFormModal trainer={editing} onSaved={saved} onClose={() => setEditing(undefined)} />}

            <StatusModal target={toggling} onDone={statusChanged} onClose={() => setToggling(null)} />
        </>
    );
}
