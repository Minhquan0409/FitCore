import { useEffect, useState } from 'react';
import { Button } from 'react-bootstrap';
import { http } from '../api/client';
import usePagedList from '../hooks/usePagedList';
import { requestKey } from '../lib/browser';
import { formatDate, formatDateTime } from '../lib/format';
import Card from './Card';
import DataTable from './DataTable';
import FormField from './FormField';
import FormModal from './FormModal';
import Pager from './Pager';
import { ErrorState, LoadingState } from './States';
import StatusBadge from './StatusBadge';

const DONE = { label: 'Đã tập', color: 'success' };
const MISSED = { label: 'Vắng, đã trừ', color: 'danger' };
const VOIDED = { label: 'Đã hoàn lại', color: 'secondary' };

/**
 * Số buổi PT còn lại và lịch sử. recordUrl có thì được trừ buổi; quyền hoàn buổi do máy chủ trả về.
 * Đổi `version` để tải lại khi gói của hội viên vừa thay đổi ở nơi khác.
 */
export default function PtSessions({ title = 'Buổi tập PT', url, recordUrl, version, onFlash }) {
    const list = usePagedList(url, {});
    const [recording, setRecording] = useState(false);
    const [voiding, setVoiding] = useState(null);

    useEffect(() => {
        if (version) {
            list.reload();
        }
    }, [version]);

    const succeeded = async (message) => {
        setRecording(false);
        setVoiding(null);
        onFlash?.({ variant: 'success', message });
        await list.reload();
    };

    const balance = list.data?.balance;
    const staff = Boolean(recordUrl);

    return (
        <Card
            title={title}
            actions={recordUrl && balance?.remaining > 0 && <Button size="sm" onClick={() => setRecording(true)}>Ghi nhận buổi tập</Button>}
        >
            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    <p className="mb-1">Còn lại: <strong data-testid="pt-remaining">{balance.remaining} buổi</strong></p>
                    {balance.packages.map((item) => (
                        <p key={item.id} className="small text-secondary mb-1">
                            {item.plan_name}: đã dùng {item.used}/{item.total}, hạn {formatDate(item.end_date)}
                        </p>
                    ))}
                    <DataTable
                        headers={['Thời gian', 'Gói', 'Huấn luyện viên', 'Trạng thái', ...(staff ? ['Người ghi', 'Thao tác'] : [])]}
                        rows={list.data.data}
                        emptyMessage="Chưa có buổi PT nào được ghi nhận."
                        renderRow={(record) => (
                            <tr key={record.id}>
                                <td className="text-nowrap">{formatDateTime(record.performed_at)}</td>
                                <td className="text-nowrap">{record.plan_name}</td>
                                <td className="text-nowrap">{record.trainer_name ?? '—'}</td>
                                <td>
                                    <StatusBadge status={record.voided ? VOIDED : record.missed ? MISSED : DONE} />
                                    {record.note && <div className="small text-secondary">{record.note}</div>}
                                    {record.voided?.reason && <div className="small text-secondary">{record.voided.by}: {record.voided.reason}</div>}
                                </td>
                                {staff && <td>{record.recorded_by}</td>}
                                {staff && (
                                    <td className="text-end">
                                        {record.can_void && (
                                            <Button size="sm" variant="outline-danger" className="text-nowrap" onClick={() => setVoiding(record)}>Hoàn buổi</Button>
                                        )}
                                    </td>
                                )}
                            </tr>
                        )}
                    />
                    <Pager meta={list.data.meta} noun="buổi" onPage={list.goTo} />
                </>
            )}

            {recording && <RecordModal url={recordUrl} onSaved={() => succeeded('Đã trừ một buổi PT.')} onClose={() => setRecording(false)} />}
            {voiding && <VoidModal record={voiding} onSaved={() => succeeded('Đã hoàn lại một buổi PT.')} onClose={() => setVoiding(null)} />}
        </Card>
    );
}

function RecordModal({ url, onSaved, onClose }) {
    // Một khóa cho mỗi lần mở: bấm lại không trừ thêm buổi.
    const [key] = useState(requestKey);

    const submit = async (values) => {
        await http.post(url, values);
        await onSaved();
    };

    return (
        <FormModal title="Ghi nhận buổi tập PT" submitLabel="Trừ một buổi" initial={{ note: '', idempotency_key: key }} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    <p className="small text-secondary">Trừ một buổi vào gói hết hạn sớm nhất. Chỉ ghi khi hội viên đã tập.</p>
                    <FormField name="note" label="Ghi chú (không bắt buộc)" value={values.note} onChange={change} error={errors.note} maxLength={255} />
                    {errors.member && <p className="text-danger small mb-0">{errors.member}</p>}
                </>
            )}
        </FormModal>
    );
}

/** Chỉ Admin thấy nút mở hộp thoại này. */
function VoidModal({ record, onSaved, onClose }) {
    const submit = async (values) => {
        await http.post(`/api/admin/pt-sessions/${record.id}/void`, values);
        await onSaved();
    };

    return (
        <FormModal title="Hoàn lại buổi PT" submitLabel="Hoàn buổi" initial={{ reason: '' }} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    <p className="small text-secondary">Buổi ngày {formatDateTime(record.performed_at)} được trả lại cho hội viên; lịch sử vẫn được giữ.</p>
                    <FormField name="reason" label="Lý do hoàn buổi" value={values.reason} onChange={change} error={errors.reason} maxLength={255} />
                </>
            )}
        </FormModal>
    );
}
