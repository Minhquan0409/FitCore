import { useState } from 'react';
import { Col, Row } from 'react-bootstrap';
import { Link } from 'react-router';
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
import { formatDateTime, formatMoney } from '../../lib/format';
import PaymentActions from './PaymentActions';

export default function Payments() {
    const list = usePagedList('/api/admin/payments', { search: '', status: '', method: '' });
    const meta = useFetch('/api/meta');
    const [flash, setFlash] = useState(null);

    const done = async (result) => {
        setFlash(result);
        await list.reload();
    };

    const renderRow = (payment) => (
        <tr key={payment.id}>
            <td className="text-nowrap">
                {payment.code}
                {payment.reference && <div className="small text-secondary">{payment.reference}</div>}
            </td>
            <td className="text-nowrap">
                <Link to={`/admin/members/${payment.member.id}`}>{payment.member.name}</Link>
                <div className="small text-secondary">{payment.member.member_code}</div>
            </td>
            <td className="text-nowrap">{payment.plan_name}</td>
            <td className="text-nowrap">
                {formatMoney(payment.amount)}
                <div className="small text-secondary">{payment.method.label}</div>
            </td>
            <td>
                <StatusBadge status={payment.status} />
                {payment.note && <div className="small text-secondary">{payment.note}</div>}
                {payment.closure && (
                    <div className="small text-secondary">
                        {payment.closure.by ?? 'Hệ thống'}, {formatDateTime(payment.closure.at)}
                        {payment.closure.reason && payment.closure.reason !== payment.note && `: ${payment.closure.reason}`}
                    </div>
                )}
            </td>
            <td className="text-nowrap">
                {formatDateTime(payment.created_at)}
                {payment.paid_at && <div className="small text-secondary">Xác nhận {formatDateTime(payment.paid_at)} bởi {payment.confirmed_by ?? 'hệ thống'}</div>}
            </td>
            <td className="text-end"><PaymentActions payment={payment} onDone={done} /></td>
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

            <Card title="Lịch sử giao dịch">
                <p className="small text-secondary">Đăng ký gói và ghi nhận thanh toán tại trang chi tiết của từng <Link to="/admin/members">hội viên</Link>.</p>
                <Row className="g-2 mb-3">
                    <Col md={6}>
                        <SearchForm label="Tìm giao dịch" placeholder="Mã giao dịch, mã tham chiếu hoặc hội viên" onSearch={(value) => list.filter('search', value)} />
                    </Col>
                    <Col sm={6} md={3}>
                        <FilterSelect label="Lọc theo phương thức" allLabel="Mọi phương thức" value={list.filters.method} options={meta.data?.payment_methods} onChange={(value) => list.filter('method', value)} />
                    </Col>
                    <Col sm={6} md={3}>
                        <FilterSelect label="Lọc theo trạng thái" allLabel="Mọi trạng thái" value={list.filters.status} options={meta.data?.payment_statuses} onChange={(value) => list.filter('status', value)} />
                    </Col>
                </Row>

                {error && <ErrorState message={error} onRetry={retry} />}
                {!error && !list.data && <LoadingState />}
                {!error && list.data && (
                    <>
                        <DataTable
                            headers={['Mã', 'Hội viên', 'Gói', 'Số tiền', 'Trạng thái', 'Thời gian', 'Thao tác']}
                            rows={list.data.data}
                            renderRow={renderRow}
                            emptyMessage="Không có giao dịch phù hợp."
                        />
                        <Pager meta={list.data.meta} noun="giao dịch" onPage={list.goTo} />
                    </>
                )}
            </Card>
        </>
    );
}
