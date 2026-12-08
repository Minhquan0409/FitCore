import { useState } from 'react';
import { Button } from 'react-bootstrap';
import { http, parseError } from '../../api/client';
import Card from '../../components/Card';
import ConfirmModal from '../../components/ConfirmModal';
import CurrentPackage from '../../components/CurrentPackage';
import DataTable from '../../components/DataTable';
import Pager from '../../components/Pager';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import usePagedList from '../../hooks/usePagedList';
import { formatMoney, formatPeriod } from '../../lib/format';
import PaymentActions from './PaymentActions';
import { CancelModal, PaymentModal, RegisterModal, SuspendModal } from './SubscriptionModals';

export default function MemberSubscriptions({ member, methods, onFlash }) {
    const list = usePagedList(`/api/admin/members/${member.id}/subscriptions`, {});
    const [registering, setRegistering] = useState(false);
    const [paying, setPaying] = useState(null);
    const [cancelling, setCancelling] = useState(null);
    const [suspending, setSuspending] = useState(null);
    const [resuming, setResuming] = useState(false);
    const suspended = list.data?.summary.suspended;
    const registerLabel = list.data?.summary.next_type === 'renewal' ? 'Gia hạn gói' : 'Đăng ký gói';

    const done = async (flash) => {
        onFlash(flash);
        await list.reload();
    };

    const succeeded = (message) => {
        setRegistering(false);
        setPaying(null);
        setCancelling(null);
        setSuspending(null);

        return done({ variant: 'success', message });
    };

    const resume = async () => {
        let flash = { variant: 'success', message: 'Đã mở lại gói và cộng bù số ngày đã ngưng.' };

        try {
            await http.post(`/api/admin/subscriptions/${suspended.id}/resume`);
        } catch (failure) {
            const { message, fields } = parseError(failure);
            flash = { variant: 'danger', message: fields.subscription ?? message };
        }

        setResuming(false);
        await done(flash);
    };

    const renderRow = (subscription) => (
        <tr key={subscription.id}>
            <td>
                <div className="text-nowrap">{subscription.plan_name}</div>
                <div className="small text-secondary">{subscription.type.label} · {formatMoney(subscription.price)}</div>
                {subscription.pt && <div className="small text-secondary">{subscription.pt.total} buổi PT</div>}
            </td>
            <td className="text-nowrap">{formatPeriod(subscription.start_date, subscription.end_date)}</td>
            <td>
                <StatusBadge status={subscription.state} />
                {subscription.cancellation && <div className="small text-secondary">{subscription.cancellation.reason}</div>}
                {subscription.suspension && <div className="small text-secondary">{subscription.suspension.reason}</div>}
            </td>
            <td>
                {subscription.payments.length === 0 && <span className="text-secondary">Chưa có</span>}
                {subscription.payments.map((payment) => (
                    <div key={payment.id} className="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span className="text-nowrap">{payment.code} · {payment.method.label}</span>
                        <StatusBadge status={payment.status} />
                        <PaymentActions payment={payment} onDone={done} />
                    </div>
                ))}
            </td>
            <td className="text-nowrap text-end">
                {subscription.can_pay && (
                    <Button size="sm" variant="outline-secondary" onClick={() => setPaying(subscription)}>Ghi nhận thanh toán</Button>
                )}
                {subscription.can_suspend && (
                    <Button size="sm" variant="outline-secondary" onClick={() => setSuspending(subscription)}>Tạm ngưng</Button>
                )}
                {subscription.can_cancel && (
                    <Button size="sm" variant="outline-danger" className="ms-2" onClick={() => setCancelling(subscription)}>Hủy gói</Button>
                )}
            </td>
        </tr>
    );

    return (
        <Card
            title="Gói tập và thanh toán"
            actions={list.data && !suspended && member.status.value === 'active' && (
                <Button size="sm" onClick={() => setRegistering(true)}>{registerLabel}</Button>
            )}
        >
            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    <CurrentPackage
                        summary={list.data.summary}
                        actions={<Button size="sm" onClick={() => setResuming(true)}>Mở lại gói</Button>}
                    />
                    <DataTable
                        headers={['Gói', 'Thời hạn', 'Trạng thái', 'Giao dịch', 'Thao tác']}
                        rows={list.data.data}
                        renderRow={renderRow}
                        emptyMessage="Hội viên chưa đăng ký gói nào."
                    />
                    <Pager meta={list.data.meta} noun="lượt đăng ký" onPage={list.goTo} />
                </>
            )}

            {registering && (
                <RegisterModal
                    title={registerLabel}
                    memberId={member.id}
                    onSaved={(subscription) => succeeded(`Đã tạo đăng ký ${subscription.plan_name}, đang chờ thanh toán.`)}
                    onClose={() => setRegistering(false)}
                />
            )}
            {paying && (
                <PaymentModal
                    subscription={paying}
                    methods={methods}
                    onSaved={(payment) => succeeded(`Đã ghi nhận ${payment.code}. Xác nhận khi đã nhận đủ tiền.`)}
                    onClose={() => setPaying(null)}
                />
            )}
            {suspending && (
                <SuspendModal subscription={suspending} onSaved={() => succeeded(`Đã tạm ngưng ${suspending.plan_name}.`)} onClose={() => setSuspending(null)} />
            )}
            <ConfirmModal show={resuming} title="Mở lại gói tập" onConfirm={resume} onClose={() => setResuming(false)}>
                Mở lại mọi gói đang tạm ngưng. Số ngày đã ngưng được cộng vào ngày kết thúc, gói chưa bắt đầu được dời tương ứng.
            </ConfirmModal>
            {cancelling && (
                <CancelModal subscription={cancelling} onSaved={() => succeeded(`Đã hủy ${cancelling.plan_name}.`)} onClose={() => setCancelling(null)} />
            )}
        </Card>
    );
}
