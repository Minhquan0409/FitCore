import { useState } from 'react';
import { Button, Modal } from 'react-bootstrap';
import { http, parseError } from '../api/client';
import useFetch from '../hooks/useFetch';
import { formatDateTime, formatSessionTime } from '../lib/format';
import ConfirmModal from './ConfirmModal';
import DataTable from './DataTable';
import Flash from './Flash';
import { ErrorState, LoadingState } from './States';
import StatusBadge from './StatusBadge';

/**
 * Danh sách đặt chỗ của một buổi học. Huấn luyện viên chỉ xem; Admin hủy được chỗ khi
 * buổi còn mở (canCancel). Chỉ mount khi đang mở.
 */
export default function ClassBookingsModal({ session, canCancel = false, onChanged, onClose }) {
    const list = useFetch(`/api/staff/class-sessions/${session.id}/bookings`);
    const [cancelling, setCancelling] = useState(null);
    const [flash, setFlash] = useState(null);

    const cancel = async () => {
        try {
            await http.post(`/api/admin/class-bookings/${cancelling.id}/cancel`);
            setFlash({ variant: 'success', message: `Đã hủy chỗ của ${cancelling.member.name}.` });
            await list.reload();
            onChanged?.();
        } catch (error) {
            const { message, fields } = parseError(error);
            setFlash({ variant: 'danger', message: fields.booking ?? message });
        }

        setCancelling(null);
    };

    return (
        <>
            <Modal show onHide={onClose} centered size="lg">
                <Modal.Header closeButton closeLabel="Đóng">
                    <Modal.Title as="h2" className="h5">Danh sách đặt chỗ</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="text-secondary">
                        {session.gym_class.name} · {formatSessionTime(session.starts_at, session.ends_at)} · {session.booked_count}/{session.capacity} chỗ
                    </p>
                    <Flash flash={flash} onClose={() => setFlash(null)} />
                    {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
                    {!list.error && !list.data && <LoadingState />}
                    {!list.error && list.data && (
                        <DataTable
                            headers={['Mã hội viên', 'Họ tên', 'Đặt lúc', 'Trạng thái', ...(canCancel ? ['Thao tác'] : [])]}
                            rows={list.data.data}
                            emptyMessage="Chưa có ai đặt chỗ buổi này."
                            renderRow={(booking) => (
                                <tr key={booking.id}>
                                    <td className="text-nowrap">{booking.member.member_code}</td>
                                    <td className="text-nowrap">{booking.member.name}</td>
                                    <td className="text-nowrap">{formatDateTime(booking.booked_at)}</td>
                                    <td><StatusBadge status={booking.status} /></td>
                                    {canCancel && (
                                        <td className="text-end">
                                            {booking.status.value === 'booked' && session.open && (
                                                <Button size="sm" variant="outline-danger" onClick={() => setCancelling(booking)} aria-label={`Hủy chỗ ${booking.member.name}`}>Hủy chỗ</Button>
                                            )}
                                        </td>
                                    )}
                                </tr>
                            )}
                        />
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="outline-secondary" onClick={onClose}>Đóng</Button>
                </Modal.Footer>
            </Modal>

            <ConfirmModal show={cancelling !== null} title="Hủy chỗ của hội viên" confirmLabel="Hủy chỗ" onConfirm={cancel} onClose={() => setCancelling(null)}>
                Hủy chỗ của {cancelling?.member.name}? Hội viên sẽ nhận được thông báo.
            </ConfirmModal>
        </>
    );
}
