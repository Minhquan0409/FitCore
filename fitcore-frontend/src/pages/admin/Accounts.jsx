import { useState } from 'react';
import { Button, Col, Row } from 'react-bootstrap';
import { useAuth } from '../../auth/AuthContext';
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
import AccountFormModal from './AccountFormModal';

export default function Accounts() {
    const { user, setUser } = useAuth();
    const list = usePagedList('/api/admin/users', { search: '', role: '', status: '' });
    const meta = useFetch('/api/meta');
    const [flash, setFlash] = useState(null);
    // undefined: đóng; null: thêm mới; object: đang sửa.
    const [editing, setEditing] = useState(undefined);
    const [toggling, setToggling] = useState(null);

    const saved = (account) => {
        const isNew = editing === null;
        setEditing(undefined);
        setFlash({ variant: 'success', message: isNew ? `Đã tạo tài khoản ${account.email}.` : `Đã cập nhật ${account.email}.` });

        if (account.id === user.id) {
            setUser(account);
        }

        list.reload();
    };

    const statusChanged = async (result) => {
        setFlash(result);
        await list.reload();
        setToggling(null);
    };

    const renderRow = (account) => (
        <tr key={account.id}>
            <td className="text-nowrap">{account.name}{account.id === user.id && <span className="text-secondary"> (bạn)</span>}</td>
            <td>{account.email}</td>
            <td className="text-nowrap">{account.phone ?? '—'}</td>
            <td><StatusBadge status={account.role} /></td>
            <td><StatusBadge status={account.status} /></td>
            <td className="text-nowrap text-end">
                <Button size="sm" variant="outline-secondary" onClick={() => setEditing(account)} aria-label={`Sửa ${account.email}`}>
                    Sửa
                </Button>
                {account.id !== user.id && (
                    <StatusButton className="ms-2" status={account.status} email={account.email} onClick={() => setToggling({ ...account, user_id: account.id })} />
                )}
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

            <Card title="Danh sách tài khoản" actions={<Button size="sm" onClick={() => setEditing(null)}>Thêm quản trị viên</Button>}>
                <p className="text-secondary small">
                    Tại đây chỉ tạo được quản trị viên. Hội viên và huấn luyện viên được tạo ở trang tương ứng.
                </p>
                <Row className="g-2 mb-3">
                    <Col md={6}>
                        <SearchForm label="Tìm tài khoản" placeholder="Tên, email hoặc số điện thoại" onSearch={(value) => list.filter('search', value)} />
                    </Col>
                    <Col sm={6} md={3}>
                        <FilterSelect label="Lọc theo vai trò" allLabel="Mọi vai trò" value={list.filters.role} options={meta.data?.roles} onChange={(value) => list.filter('role', value)} />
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
                            headers={['Họ tên', 'Email', 'Điện thoại', 'Vai trò', 'Trạng thái', 'Thao tác']}
                            rows={list.data.data}
                            renderRow={renderRow}
                            emptyMessage="Không có tài khoản phù hợp."
                        />
                        <Pager meta={list.data.meta} noun="tài khoản" onPage={list.goTo} />
                    </>
                )}
            </Card>

            {editing !== undefined && (
                <AccountFormModal account={editing} isSelf={editing?.id === user.id} onSaved={saved} onClose={() => setEditing(undefined)} />
            )}

            <StatusModal
                target={toggling}
                note={toggling?.role.value === 'member' ? 'Phân công huấn luyện viên hiện tại (nếu có) sẽ kết thúc.' : null}
                onDone={statusChanged}
                onClose={() => setToggling(null)}
            />
        </>
    );
}
