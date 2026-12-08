import { useState } from 'react';
import { Button, Col, Row } from 'react-bootstrap';
import { http, parseError } from '../../api/client';
import Card from '../../components/Card';
import ConfirmModal from '../../components/ConfirmModal';
import DataTable from '../../components/DataTable';
import FilterSelect from '../../components/FilterSelect';
import Flash from '../../components/Flash';
import Pager from '../../components/Pager';
import SearchForm from '../../components/SearchForm';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import useFetch from '../../hooks/useFetch';
import usePagedList from '../../hooks/usePagedList';
import { formatMoney, formatPlanContents } from '../../lib/format';
import PlanFormModal from './PlanFormModal';

export default function Plans() {
    const list = usePagedList('/api/admin/membership-plans', { search: '', status: '', category: '' });
    const meta = useFetch('/api/meta');
    const [flash, setFlash] = useState(null);
    // undefined: đóng; null: thêm mới; object: đang sửa.
    const [editing, setEditing] = useState(undefined);
    const [toggling, setToggling] = useState(null);
    const stopping = toggling?.status.value === 'active';

    const saved = (plan) => {
        const isNew = editing === null;
        setEditing(undefined);
        setFlash({ variant: 'success', message: isNew ? `Đã thêm ${plan.name}.` : `Đã cập nhật ${plan.name}.` });
        list.reload();
    };

    const toggleStatus = async () => {
        try {
            await http.patch(`/api/admin/membership-plans/${toggling.id}/status`, { status: stopping ? 'inactive' : 'active' });
            setFlash({ variant: 'success', message: `Đã ${stopping ? 'ngừng áp dụng' : 'áp dụng lại'} ${toggling.name}.` });
            await list.reload();
        } catch (error) {
            const { message, fields } = parseError(error);
            setFlash({ variant: 'danger', message: fields.status ?? message });
        }

        setToggling(null);
    };

    const renderRow = (plan) => {
        const action = plan.status.value === 'active' ? 'Ngừng áp dụng' : 'Áp dụng lại';

        return (
            <tr key={plan.id}>
                <td className="text-nowrap">
                    {plan.name}
                    {plan.code && <div className="small text-secondary">{plan.code}</div>}
                </td>
                <td className="text-nowrap">
                    <StatusBadge status={plan.category} />
                    {plan.gym_class && <div className="small text-secondary">{plan.gym_class.name}</div>}
                </td>
                <td className="text-nowrap">{formatPlanContents(plan)}</td>
                <td className="text-nowrap">{formatMoney(plan.price)}</td>
                <td className="fc-pre-line">{plan.benefits ?? '—'}</td>
                <td><StatusBadge status={plan.status} /></td>
                <td className="text-nowrap text-end">
                    <Button size="sm" variant="outline-secondary" onClick={() => setEditing(plan)} aria-label={`Sửa ${plan.name}`}>Sửa</Button>
                    <Button size="sm" className="ms-2" variant={plan.status.value === 'active' ? 'outline-danger' : 'outline-success'} onClick={() => setToggling(plan)} aria-label={`${action} ${plan.name}`}>
                        {action}
                    </Button>
                </td>
            </tr>
        );
    };

    const error = list.error ?? meta.error;
    const retry = () => {
        list.reload();
        meta.reload();
    };

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card title="Danh sách gói tập" actions={<Button size="sm" onClick={() => setEditing(null)}>Thêm gói tập</Button>}>
                <Row className="g-2 mb-3">
                    <Col md={6}>
                        <SearchForm label="Tìm gói tập" placeholder="Tên hoặc mã gói" onSearch={(value) => list.filter('search', value)} />
                    </Col>
                    <Col sm={6} md={3}>
                        <FilterSelect label="Lọc theo loại" allLabel="Mọi loại" value={list.filters.category} options={meta.data?.plan_categories} onChange={(value) => list.filter('category', value)} />
                    </Col>
                    <Col sm={6} md={3}>
                        <FilterSelect label="Lọc theo trạng thái" allLabel="Mọi trạng thái" value={list.filters.status} options={meta.data?.catalog_statuses} onChange={(value) => list.filter('status', value)} />
                    </Col>
                </Row>

                {error && <ErrorState message={error} onRetry={retry} />}
                {!error && !list.data && <LoadingState />}
                {!error && list.data && (
                    <>
                        <DataTable
                            headers={['Tên gói', 'Loại', 'Nội dung', 'Giá', 'Quyền lợi', 'Trạng thái', 'Thao tác']}
                            rows={list.data.data}
                            renderRow={renderRow}
                            emptyMessage="Không có gói tập phù hợp."
                        />
                        <Pager meta={list.data.meta} noun="gói tập" onPage={list.goTo} />
                    </>
                )}
            </Card>

            {editing !== undefined && <PlanFormModal plan={editing} categories={meta.data?.plan_categories} onSaved={saved} onClose={() => setEditing(undefined)} />}

            <ConfirmModal show={toggling !== null} title={stopping ? 'Ngừng áp dụng gói tập' : 'Áp dụng lại gói tập'} onConfirm={toggleStatus} onClose={() => setToggling(null)}>
                {stopping
                    ? `${toggling?.name} sẽ không còn dùng cho đăng ký mới. Các đăng ký đã có không bị ảnh hưởng.`
                    : `${toggling?.name} sẽ dùng được cho đăng ký mới.`}
            </ConfirmModal>
        </>
    );
}
