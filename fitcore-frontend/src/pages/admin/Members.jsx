import { useState } from 'react';
import { Button, Col, Row } from 'react-bootstrap';
import { Link, useSearchParams } from 'react-router';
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
import MemberFormModal from './MemberFormModal';

export const END_ASSIGNMENT_NOTE = 'Phân công huấn luyện viên hiện tại (nếu có) sẽ kết thúc.';

export default function Members() {
    const [params] = useSearchParams();

    // Đổi tham số trên URL (ví dụ bấm lại menu) thì khởi tạo lại bộ lọc.
    return <MemberList key={params.toString()} trainer={params.get('trainer') ?? ''} status={params.get('status') ?? ''} />;
}

function MemberList({ trainer, status }) {
    const list = usePagedList('/api/admin/members', { search: '', status, trainer });
    const meta = useFetch('/api/meta');
    const trainers = useFetch('/api/admin/trainers/options');
    const [flash, setFlash] = useState(null);
    // undefined: đóng; null: thêm mới; object: đang sửa.
    const [editing, setEditing] = useState(undefined);
    const [toggling, setToggling] = useState(null);

    const saved = (member) => {
        const isNew = editing === null;
        setEditing(undefined);
        setFlash({ variant: 'success', message: isNew ? `Đã thêm hội viên ${member.member_code}.` : `Đã cập nhật ${member.member_code}.` });
        list.reload();
    };

    const statusChanged = async (result) => {
        setFlash(result);
        await list.reload();
        setToggling(null);
    };

    const trainerOptions = [
        { value: 'none', label: 'Chưa phân công' },
        ...(trainers.data?.data ?? []).map((item) => ({ value: String(item.id), label: `${item.name} (${item.trainer_code})` })),
    ];

    const renderRow = (member) => (
        <tr key={member.id}>
            <td className="text-nowrap">{member.member_code}</td>
            <td className="text-nowrap">{member.name}</td>
            <td>
                {member.email}
                {member.phone && <div className="small text-secondary">{member.phone}</div>}
            </td>
            <td className="text-nowrap">{member.trainer?.name ?? <span className="text-secondary">Chưa phân công</span>}</td>
            <td><StatusBadge status={member.status} /></td>
            <td className="text-nowrap text-end">
                <Link to={`/admin/members/${member.id}`} className="btn btn-sm btn-outline-secondary" aria-label={`Xem ${member.email}`}>Xem</Link>
                <Button size="sm" variant="outline-secondary" className="ms-2" onClick={() => setEditing(member)} aria-label={`Sửa ${member.email}`}>Sửa</Button>
                <StatusButton className="ms-2" status={member.status} email={member.email} onClick={() => setToggling(member)} />
            </td>
        </tr>
    );

    const error = list.error ?? meta.error ?? trainers.error;
    const retry = () => {
        list.reload();
        meta.reload();
        trainers.reload();
    };

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card title="Danh sách hội viên" actions={<Button size="sm" onClick={() => setEditing(null)}>Thêm hội viên</Button>}>
                <Row className="g-2 mb-3">
                    <Col md={6}>
                        <SearchForm label="Tìm hội viên" placeholder="Mã, tên, email hoặc số điện thoại" onSearch={(value) => list.filter('search', value)} />
                    </Col>
                    <Col sm={6} md={3}>
                        <FilterSelect label="Lọc theo huấn luyện viên" allLabel="Mọi huấn luyện viên" value={list.filters.trainer} options={trainerOptions} onChange={(value) => list.filter('trainer', value)} />
                    </Col>
                    <Col sm={6} md={3}>
                        <FilterSelect label="Lọc theo trạng thái" allLabel="Mọi trạng thái" value={list.filters.status} options={meta.data?.account_statuses} onChange={(value) => list.filter('status', value)} />
                    </Col>
                </Row>

                {error && <ErrorState message={error} onRetry={retry} />}
                {!error && !list.data && <LoadingState />}
                {!error && list.data && (
                    <>
                        <DataTable
                            headers={['Mã', 'Họ tên', 'Liên hệ', 'Huấn luyện viên', 'Trạng thái', 'Thao tác']}
                            rows={list.data.data}
                            renderRow={renderRow}
                            emptyMessage="Không có hội viên phù hợp."
                        />
                        <Pager meta={list.data.meta} noun="hội viên" onPage={list.goTo} />
                    </>
                )}
            </Card>

            {editing !== undefined && (
                <MemberFormModal member={editing} genders={meta.data?.genders} onSaved={saved} onClose={() => setEditing(undefined)} />
            )}

            <StatusModal target={toggling} note={END_ASSIGNMENT_NOTE} onDone={statusChanged} onClose={() => setToggling(null)} />
        </>
    );
}
