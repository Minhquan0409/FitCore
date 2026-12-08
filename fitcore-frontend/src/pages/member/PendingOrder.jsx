import { useState } from 'react';
import { Button } from 'react-bootstrap';
import { Link } from 'react-router';
import { http, parseError } from '../../api/client';
import Card from '../../components/Card';
import ConfirmModal from '../../components/ConfirmModal';
import { formatMoney, formatPlanContents } from '../../lib/format';

/** Đơn chờ thanh toán của hội viên; việc trả tiền làm ở trang thanh toán. */
export default function PendingOrder({ order, onDone }) {
    const [cancelling, setCancelling] = useState(false);

    const waiting = order.payments.find((payment) => payment.status.value === 'pending');

    const cancel = async () => {
        let flash = { variant: 'success', message: 'Đã hủy đơn.' };

        try {
            await http.post(`/api/my/subscriptions/${order.id}/cancel`);
        } catch (failure) {
            const { message, fields } = parseError(failure);
            flash = { variant: 'danger', message: fields.subscription ?? message };
        }

        setCancelling(false);
        await onDone(flash);
    };

    return (
        <Card title="Đơn chờ thanh toán">
            <p><strong>{order.plan_name}</strong> · {formatPlanContents({ duration_days: order.duration_days, pt_sessions: order.pt?.total })} · {formatMoney(order.price)}</p>

            {waiting ? (
                <p className="mb-0 text-secondary">
                    Giao dịch {waiting.code} ({waiting.method.label}{waiting.reference ? `, mã ${waiting.reference}` : ''}) đang chờ quầy xác nhận. Gói được kích hoạt sau khi xác nhận.
                </p>
            ) : (
                <div className="d-flex flex-wrap gap-2">
                    <Button as={Link} to="/my/checkout">Thanh toán ngay</Button>
                    <Button variant="outline-danger" onClick={() => setCancelling(true)}>Hủy đơn</Button>
                </div>
            )}

            <ConfirmModal show={cancelling} title="Hủy đơn mua" onConfirm={cancel} onClose={() => setCancelling(false)}>
                Hủy đơn {order.plan_name}? Nếu bạn đã trả tiền, đừng hủy mà hãy liên hệ quầy.
            </ConfirmModal>
        </Card>
    );
}
