import { useState } from 'react';
import { Button, Col, Row } from 'react-bootstrap';
import { http } from '../../api/client';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import FilterSelect from '../../components/FilterSelect';
import Flash from '../../components/Flash';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import Pager from '../../components/Pager';
import SearchForm from '../../components/SearchForm';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import useFetch from '../../hooks/useFetch';
import usePagedList from '../../hooks/usePagedList';
import { formatMoney } from '../../lib/format';

/** Bộ môn (Yoga, Zumba…) dùng cho gói bộ môn và buổi học; chỉ ngừng áp dụng, không xóa. */
export default function GymClasses() {
    const list = usePagedList('/api/admin/gym-classes', { search: '', status: '' });
    const meta = useFetch('/api/meta');
    const [flash, setFlash] = useState(null);
    // undefined: đóng; null: thêm mới; object: đang sửa.
    const [editing, setEditing] = useState(undefined);

    const submit = async (values) => {
        const { data } = editing
            ? await http.put(`/api/admin/gym-classes/${editing.id}`, values)
            : await http.post('/api/admin/gym-classes', values);
        setFlash({ variant: 'success', message: editing ? `Đã cập nhật ${data.data.name}.` : `Đã thêm ${data.data.name}.` });
        setEditing(undefined);
        list.reload();
    };

    const error = list.error ?? meta.error;

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card title="Bộ môn" actions={<Button size="sm" onClick={() => setEditing(null)}>Thêm bộ môn</Button>}>
                <Row className="g-2 mb-3">
                    <Col md={8}>
                        <SearchForm label="Tìm bộ môn" placeholder="Tên bộ môn" onSearch={(value) => list.filter('search', value)} />
                    </Col>
                    <Col md={4}>
                        <FilterSelect label="Lọc theo trạng thái" allLabel="Mọi trạng thái" value={list.filters.status} options={meta.data?.catalog_statuses} onChange={(value) => list.filter('status', value)} />
                    </Col>
                </Row>

                {error && <ErrorState message={error} onRetry={() => { list.reload(); meta.reload(); }} />}
                {!error && !list.data && <LoadingState />}
                {!error && list.data && (
                    <>
                        <DataTable
                            headers={['Tên bộ môn', 'Mô tả', 'Đơn giá dạy', 'Số buổi học', 'Trạng thái', 'Thao tác']}
                            rows={list.data.data}
                            emptyMessage="Không có bộ môn phù hợp."
                            renderRow={(item) => (
                                <tr key={item.id}>
                                    <td className="text-nowrap">{item.name}</td>
                                    <td className="fc-pre-line">{item.description ?? '—'}</td>
                                    <td className="text-nowrap">
                                        {item.teaching_fee === null ? 'Chưa đặt' : `${formatMoney(item.teaching_fee)} + ${formatMoney(item.on_time_bonus)}`}
                                    </td>
                                    <td>{item.sessions_count}</td>
                                    <td><StatusBadge status={item.status} /></td>
                                    <td className="text-end text-nowrap">
                                        <Button size="sm" variant="outline-secondary" onClick={() => setEditing(item)} aria-label={`Sửa ${item.name}`}>Sửa</Button>
                                    </td>
                                </tr>
                            )}
                        />
                        <Pager meta={list.data.meta} noun="bộ môn" onPage={list.goTo} />
                    </>
                )}
            </Card>

            {editing !== undefined && (
                <FormModal
                    title={editing ? 'Sửa bộ môn' : 'Thêm bộ môn'}
                    initial={{
                        name: editing?.name ?? '',
                        description: editing?.description ?? '',
                        status: editing?.status.value ?? 'active',
                        teaching_fee: editing?.teaching_fee ?? '',
                        on_time_bonus: editing?.on_time_bonus ?? '',
                    }}
                    onSubmit={submit}
                    onClose={() => setEditing(undefined)}
                >
                    {({ values, change, errors }) => (
                        <>
                            <FormField name="name" label="Tên bộ môn" value={values.name} onChange={change} error={errors.name} maxLength={255} />
                            <FormField as="textarea" rows={3} name="description" label="Mô tả" value={values.description} onChange={change} error={errors.description} />
                            <FormField type="number" min={0} step={1000} name="teaching_fee" label="Tiền dạy mỗi buổi (đ)" value={values.teaching_fee} onChange={change} error={errors.teaching_fee} />
                            <FormField type="number" min={0} step={1000} name="on_time_bonus" label="Thưởng đúng giờ mỗi buổi (đ)" value={values.on_time_bonus} onChange={change} error={errors.on_time_bonus} />
                            <p className="small text-secondary">Huấn luyện viên vào lớp muộn quá 5 phút chỉ nhận tiền dạy. Đổi đơn giá không ảnh hưởng buổi đã xếp.</p>
                            {editing && (
                                <FormField as="select" name="status" label="Trạng thái" value={values.status} onChange={change} error={errors.status}>
                                    {meta.data?.catalog_statuses.map((status) => <option key={status.value} value={status.value}>{status.label}</option>)}
                                </FormField>
                            )}
                            {editing && <p className="small text-secondary mb-0">Bộ môn ngừng áp dụng không nhận thêm buổi học hay lượt đặt chỗ mới; dữ liệu cũ được giữ nguyên.</p>}
                        </>
                    )}
                </FormModal>
            )}
        </>
    );
}
