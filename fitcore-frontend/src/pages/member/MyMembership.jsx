import { useState } from 'react';
import { Link, useLocation } from 'react-router';
import Card from '../../components/Card';
import CurrentPackage from '../../components/CurrentPackage';
import DataTable from '../../components/DataTable';
import Flash from '../../components/Flash';
import Pager from '../../components/Pager';
import MyPtAppointments from '../../components/MyPtAppointments';
import PtSessions from '../../components/PtSessions';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import useFetch from '../../hooks/useFetch';
import usePagedList from '../../hooks/usePagedList';
import { formatDateTime, formatMoney, formatPeriod } from '../../lib/format';
import PendingOrder from './PendingOrder';
import PlanShop from './PlanShop';

export default function MyMembership() {
    const subscriptions = usePagedList('/api/my/subscriptions', {});
    const payments = usePagedList('/api/my/payments', {});
    const shop = useFetch('/api/my/plans');
    // Trang thanh toán chuyển thông báo kết quả về đây.
    const [flash, setFlash] = useState(useLocation().state?.flash ?? null);
    const summary = subscriptions.data?.summary;

    const done = async (result) => {
        setFlash(result);
        await Promise.all([subscriptions.reload(), payments.reload()]);
    };

    const blockedReason = () => {
        if (summary.suspended) {
            return 'Bạn đang tạm ngưng gói tập. Hãy liên hệ quầy để mở lại trước khi mua thêm.';
        }

        return summary.pending ? 'Bạn đang có một đơn chờ thanh toán. Hãy thanh toán hoặc hủy đơn đó trước.' : null;
    };

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            {summary?.pending && <PendingOrder order={summary.pending} onDone={done} />}

            <Card title="Gói tập của tôi">
                <Listing list={subscriptions}>
                    {(data) => (
                        <>
                            <CurrentPackage summary={data.summary} />
                            <DataTable
                                headers={['Gói', 'Loại', 'Thời hạn', 'Giá', 'Trạng thái']}
                                rows={data.data}
                                emptyMessage="Bạn chưa đăng ký gói tập nào. Hãy chọn một gói bên dưới."
                                renderRow={(subscription) => (
                                    <tr key={subscription.id}>
                                        <td className="text-nowrap">
                                            {subscription.plan_name}
                                            <div className="small text-secondary">{subscription.class_name ?? subscription.category.label}</div>
                                        </td>
                                        <td className="text-nowrap">{subscription.type.label}</td>
                                        <td className="text-nowrap">{formatPeriod(subscription.start_date, subscription.end_date)}</td>
                                        <td className="text-nowrap">{formatMoney(subscription.price)}</td>
                                        <td><StatusBadge status={subscription.state} /></td>
                                    </tr>
                                )}
                            />
                            <Pager meta={data.meta} noun="lượt đăng ký" onPage={subscriptions.goTo} />
                        </>
                    )}
                </Listing>
            </Card>

            {shop.error && <ErrorState message={shop.error} onRetry={shop.reload} />}
            {shop.data && summary && (
                <PlanShop plans={shop.data.data} renewing={summary.next_type === 'renewal'} blockedReason={blockedReason()} />
            )}

            <MyPtAppointments />

            <PtSessions title="Buổi PT của tôi" url="/api/my/pt-sessions" version={flash} />

            <Card title="Lịch sử thanh toán">
                <Listing list={payments}>
                    {(data) => (
                        <>
                            <DataTable
                                headers={['Mã', 'Gói', 'Số tiền', 'Phương thức', 'Trạng thái', 'Thời gian', 'Phiếu thu']}
                                rows={data.data}
                                emptyMessage="Chưa có giao dịch nào."
                                renderRow={(payment) => (
                                    <tr key={payment.id}>
                                        <td className="text-nowrap">{payment.code}</td>
                                        <td className="text-nowrap">{payment.plan_name}</td>
                                        <td className="text-nowrap">{formatMoney(payment.amount)}</td>
                                        <td className="text-nowrap">{payment.method.label}</td>
                                        <td><StatusBadge status={payment.status} /></td>
                                        <td className="text-nowrap">{formatDateTime(payment.paid_at ?? payment.created_at)}</td>
                                        <td>
                                            {payment.has_receipt
                                                ? <Link className="text-nowrap" to={`/payments/${payment.id}/receipt`} aria-label={`Phiếu thu ${payment.code}`}>Xem / In</Link>
                                                : '—'}
                                        </td>
                                    </tr>
                                )}
                            />
                            <Pager meta={data.meta} noun="giao dịch" onPage={payments.goTo} />
                        </>
                    )}
                </Listing>
            </Card>
        </>
    );
}

function Listing({ list, children }) {
    if (list.error) {
        return <ErrorState message={list.error} onRetry={list.reload} />;
    }

    return list.data ? children(list.data) : <LoadingState />;
}
