import { lazy, Suspense, useState } from 'react';
import { Button, Col, Form, Row } from 'react-bootstrap';
import { http, parseError } from '../../api/client';
import usePagedList from '../../hooks/usePagedList';
import { todayIso } from '../../lib/browser';
import { formatDate } from '../../lib/format';
import Card from '../Card';
import ConfirmModal from '../ConfirmModal';
import DataTable from '../DataTable';
import FormField from '../FormField';
import FormModal from '../FormModal';
import Flash from '../Flash';
import Pager from '../Pager';
import { EmptyState, ErrorState, LoadingState } from '../States';

// Chart.js chỉ được tải khi cần vẽ biểu đồ.
const LineChart = lazy(() => import('../LineChart'));

/** [trường, nhãn, đơn vị, bước nhập]. Thứ tự này cũng là thứ tự cột của bảng lịch sử. */
const MEASURES = [
    ['weight_kg', 'Cân nặng', 'kg', 0.01],
    ['body_fat_pct', 'Tỷ lệ mỡ', '%', 0.1],
    ['muscle_mass_kg', 'Khối lượng cơ', 'kg', 0.01],
    ['height_cm', 'Chiều cao', 'cm', 0.1],
    ['chest_cm', 'Vòng ngực', 'cm', 0.1],
    ['waist_cm', 'Vòng eo', 'cm', 0.1],
    ['hip_cm', 'Vòng mông', 'cm', 0.1],
];

const show = (value, unit) => (value === null ? '—' : `${value} ${unit}`);

/**
 * Lịch sử số đo, biểu đồ và ghi số đo mới. Số đo mới luôn là bản ghi mới. `canManage` (nhân viên) thêm
 * nút sửa, xóa; hội viên xem số đo của mình qua `url` và chỉ ghi thêm.
 */
export default function ProgressPanel({ memberId, url = `/api/staff/members/${memberId}/progress`, canRecord, canManage = false }) {
    const list = usePagedList(url, {});
    const [metric, setMetric] = useState('weight_kg');
    // undefined: đóng; null: ghi mới; object: đang sửa.
    const [editing, setEditing] = useState(undefined);
    const [deleting, setDeleting] = useState(null);
    const [flash, setFlash] = useState(null);

    const saved = () => {
        const isNew = editing === null;
        setEditing(undefined);
        setFlash({ variant: 'success', message: isNew ? 'Đã ghi nhận số đo mới.' : 'Đã cập nhật số đo.' });
        list.reload();
    };

    const remove = async () => {
        try {
            await http.delete(`/api/staff/progress/${deleting.id}`);
            setFlash({ variant: 'success', message: `Đã xóa số đo ngày ${formatDate(deleting.recorded_on)}.` });
        } catch (error) {
            setFlash({ variant: 'danger', message: parseError(error).message });
        }

        setDeleting(null);
        await list.reload();
    };

    const [, label, unit] = MEASURES.find(([field]) => field === metric);
    const points = (list.data?.chart ?? []).filter((row) => row[metric] !== null).map((row) => ({ label: formatDate(row.recorded_on), value: row[metric] }));
    const summary = list.data?.summary;

    return (
        <>
            <Card title="Tiến độ" actions={canRecord && <Button size="sm" onClick={() => setEditing(null)}>Ghi số đo mới</Button>}>
                <Flash flash={flash} onClose={() => setFlash(null)} />
                {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
                {!list.error && !list.data && <LoadingState />}
                {!list.error && list.data && (
                    <>
                        <Row className="g-3 mb-3">
                            <Col sm={4}><p className="mb-0 small text-secondary">Số lần đo</p><p className="fs-4 fw-bold mb-0" data-testid="progress-count">{summary.count}</p></Col>
                            <Col sm={4}><p className="mb-0 small text-secondary">Cân nặng hiện tại</p><p className="fs-4 fw-bold mb-0">{show(summary.latest_weight_kg, 'kg')}</p></Col>
                            <Col sm={4}>
                                <p className="mb-0 small text-secondary">Thay đổi so với lần đo đầu</p>
                                <p className="fs-4 fw-bold mb-0" data-testid="weight-change">{summary.weight_change_kg === null ? '—' : `${summary.weight_change_kg > 0 ? '+' : ''}${summary.weight_change_kg} kg`}</p>
                            </Col>
                        </Row>

                        <Form.Group controlId="progress-metric" className="mb-2" style={{ maxWidth: '16rem' }}>
                            <Form.Label className="small">Chỉ số trên biểu đồ</Form.Label>
                            <Form.Select value={metric} onChange={(event) => setMetric(event.target.value)}>
                                {MEASURES.map(([field, text]) => <option key={field} value={field}>{text}</option>)}
                            </Form.Select>
                        </Form.Group>
                        {points.length === 0 ? (
                            <EmptyState message={`Chưa có số đo ${label.toLowerCase()}.`} icon="graph-up" />
                        ) : (
                            <Suspense fallback={<LoadingState />}>
                                <LineChart title={`Biểu đồ ${label.toLowerCase()} theo ngày đo`} categoryHeader="Ngày đo" valueHeader={`${label} (${unit})`} points={points} />
                            </Suspense>
                        )}
                    </>
                )}
            </Card>

            {list.data && (
                <Card title="Lịch sử số đo">
                    <DataTable
                        headers={['Ngày đo', ...MEASURES.map(([, text]) => text), 'Kết quả tập luyện', ...(canManage ? ['Người ghi', 'Thao tác'] : [])]}
                        rows={list.data.data}
                        emptyMessage="Chưa có số đo nào."
                        renderRow={(record) => (
                            <tr key={record.id}>
                                <td className="text-nowrap">{formatDate(record.recorded_on)}</td>
                                {MEASURES.map(([field, , measureUnit]) => <td key={field} className="text-nowrap">{show(record[field], measureUnit)}</td>)}
                                <td>
                                    {record.training_result ?? '—'}
                                    {record.note && <div className="small text-secondary">{record.note}</div>}
                                </td>
                                {canManage && <td className="text-nowrap">{record.recorded_by}{record.edited && <div className="small text-secondary">Đã sửa</div>}</td>}
                                {canManage && (
                                    <td className="text-nowrap text-end">
                                        <Button size="sm" variant="outline-secondary" onClick={() => setEditing(record)} aria-label={`Sửa số đo ${formatDate(record.recorded_on)}`}>Sửa</Button>
                                        <Button size="sm" variant="outline-danger" className="ms-2" onClick={() => setDeleting(record)} aria-label={`Xóa số đo ${formatDate(record.recorded_on)}`}>Xóa</Button>
                                    </td>
                                )}
                            </tr>
                        )}
                    />
                    <Pager meta={list.data.meta} noun="lần đo" onPage={list.goTo} />
                </Card>
            )}

            {editing !== undefined && <RecordModal url={url} record={editing} onSaved={saved} onClose={() => setEditing(undefined)} />}

            <ConfirmModal show={deleting !== null} title="Xóa số đo" confirmLabel="Xóa số đo" onConfirm={remove} onClose={() => setDeleting(null)}>
                Số đo ngày {deleting && formatDate(deleting.recorded_on)} sẽ bị xóa khỏi lịch sử và biểu đồ. Việc xóa được ghi lại trong nhật ký hoạt động.
            </ConfirmModal>
        </>
    );
}

/** Ghi số đo mới (record = null) hoặc sửa một bản ghi. */
function RecordModal({ url, record, onSaved, onClose }) {
    const initial = {
        recorded_on: record?.recorded_on ?? todayIso(),
        training_result: record?.training_result ?? '',
        note: record?.note ?? '',
        ...Object.fromEntries(MEASURES.map(([field]) => [field, record?.[field] ?? ''])),
    };

    const submit = async (values) => {
        await (record ? http.put(`/api/staff/progress/${record.id}`, values) : http.post(url, values));
        onSaved();
    };

    return (
        <FormModal title={record ? 'Sửa số đo' : 'Ghi số đo mới'} size="lg" initial={initial} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    <p className="small text-secondary">{record ? 'Giá trị cũ được lưu trong nhật ký hoạt động. Ô để trống nghĩa là không có số đo đó.' : 'Số đo mới được thêm vào lịch sử, không ghi đè số đo cũ. Chỉ cần nhập những chỉ số đã đo.'}</p>
                    <FormField type="date" name="recorded_on" label="Ngày đo" value={values.recorded_on} max={todayIso()} onChange={change} error={errors.recorded_on} />
                    <Row>
                        {MEASURES.map(([field, text, unit, step]) => (
                            <Col key={field} xs={6} md={4}>
                                <FormField type="number" step={step} min={0} name={field} label={`${text} (${unit})`} value={values[field]} onChange={change} error={errors[field]} />
                            </Col>
                        ))}
                    </Row>
                    <FormField as="textarea" rows={2} name="training_result" label="Kết quả tập luyện" value={values.training_result} onChange={change} error={errors.training_result} maxLength={1000} />
                    <FormField name="note" label="Ghi chú" value={values.note} onChange={change} error={errors.note} maxLength={255} />
                </>
            )}
        </FormModal>
    );
}
