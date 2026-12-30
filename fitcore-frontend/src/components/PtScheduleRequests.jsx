import { useState } from 'react';
import { Button, Modal } from 'react-bootstrap';
import { http, parseError } from '../api/client';
import useFetch from '../hooks/useFetch';
import usePagedList from '../hooks/usePagedList';
import { formatDate } from '../lib/format';
import Card from './Card';
import DataTable from './DataTable';
import FormField from './FormField';
import FormModal from './FormModal';
import { PreviewResult } from './MyFixedSchedule';
import Pager from './Pager';
import { ErrorState, LoadingState } from './States';

/** Yêu cầu lịch PT cố định chờ Admin duyệt. */
export default function PtScheduleRequests({ onDone, onFlash }) {
    const list = usePagedList('/api/admin/pt-schedules', {});
    const [approving, setApproving] = useState(null);
    const [rejecting, setRejecting] = useState(null);

    const succeeded = async (message) => {
        setApproving(null);
        setRejecting(null);
        onFlash({ variant: 'success', message });
        await list.reload();
        onDone();
    };

    const reject = async (values) => {
        await http.post(`/api/admin/pt-schedules/${rejecting.id}/reject`, values);
        await succeeded('Đã từ chối và báo cho hội viên.');
    };

    return (
        <Card title="Yêu cầu lịch cố định">
            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    <DataTable
                        headers={['Hội viên', 'Huấn luyện viên', 'Khung giờ', 'Áp dụng từ', 'Thao tác']}
                        rows={list.data.data}
                        emptyMessage="Không có yêu cầu nào đang chờ."
                        renderRow={(item) => (
                            <tr key={item.id}>
                                <td className="text-nowrap">{item.member.name}</td>
                                <td className="text-nowrap">{item.trainer_name}</td>
                                <td>{item.summary}{item.note && <div className="small text-secondary">{item.note}</div>}</td>
                                <td className="text-nowrap">{formatDate(item.starts_on)}</td>
                                <td className="text-end text-nowrap">
                                    <Button size="sm" className="me-2" onClick={() => setApproving(item)} aria-label={`Duyệt lịch của ${item.member.name}`}>Duyệt</Button>
                                    <Button size="sm" variant="outline-danger" onClick={() => setRejecting(item)} aria-label={`Từ chối lịch của ${item.member.name}`}>Từ chối</Button>
                                </td>
                            </tr>
                        )}
                    />
                    <Pager meta={list.data.meta} noun="yêu cầu" onPage={list.goTo} />
                </>
            )}

            {approving && <ApproveModal schedule={approving} onApproved={(count) => succeeded(`Đã duyệt và xếp ${count} buổi.`)} onClose={() => setApproving(null)} />}

            {rejecting && (
                <FormModal title="Từ chối lịch cố định" submitLabel="Từ chối" initial={{ reason: '' }} onSubmit={reject} onClose={() => setRejecting(null)}>
                    {({ values, change, errors }) => (
                        <>
                            <p>{rejecting.member.name}: {rejecting.summary}</p>
                            <FormField name="reason" label="Lý do" value={values.reason} onChange={change} error={errors.reason} maxLength={255} />
                        </>
                    )}
                </FormModal>
            )}
        </Card>
    );
}

/** Kiểm tra lại tình trạng hiện tại trước khi duyệt: giờ có thể đã bị người khác đặt. */
function ApproveModal({ schedule, onApproved, onClose }) {
    const preview = useFetch(`/api/admin/pt-schedules/${schedule.id}/preview`);
    const [failure, setFailure] = useState(null);
    const [busy, setBusy] = useState(false);

    const approve = async () => {
        setBusy(true);

        try {
            const { data } = await http.post(`/api/admin/pt-schedules/${schedule.id}/approve`);
            await onApproved(data.data.count);
        } catch (error) {
            const { message, fields } = parseError(error);
            setFailure(Object.values(fields)[0] ?? message);
            setBusy(false);
        }
    };

    return (
        <Modal show onHide={busy ? undefined : onClose} centered>
            <Modal.Header closeButton closeLabel="Đóng">
                <Modal.Title as="h2" className="h5">Duyệt lịch cố định</Modal.Title>
            </Modal.Header>
            <Modal.Body>
                <p>{schedule.member.name} với {schedule.trainer_name}: {schedule.summary}. Các buổi của lịch cố định cũ từ ngày áp dụng sẽ được thay.</p>
                {failure && <p className="text-danger small">{failure}</p>}
                {preview.error && <ErrorState message={preview.error} onRetry={preview.reload} />}
                {!preview.error && !preview.data && <LoadingState />}
                {preview.data && <PreviewResult preview={preview.data.data} />}
            </Modal.Body>
            <Modal.Footer>
                <Button variant="outline-secondary" onClick={onClose} disabled={busy}>Hủy bỏ</Button>
                <Button onClick={approve} disabled={busy || !preview.data?.data.count}>Duyệt và xếp lịch</Button>
            </Modal.Footer>
        </Modal>
    );
}
