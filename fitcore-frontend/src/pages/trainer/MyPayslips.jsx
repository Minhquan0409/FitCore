import { useState } from 'react';
import { Button } from 'react-bootstrap';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import Pager from '../../components/Pager';
import PayslipModal from '../../components/PayslipModal';
import { ErrorState, LoadingState } from '../../components/States';
import usePagedList from '../../hooks/usePagedList';
import { formatMoney } from '../../lib/format';

/** Phiếu lương đã duyệt của chính huấn luyện viên. */
export default function MyPayslips() {
    const list = usePagedList('/api/trainer/payslips', {});
    const [viewing, setViewing] = useState(null);

    return (
        <Card title="Lương của tôi">
            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    <DataTable
                        headers={['Tháng', 'Ngày công', 'Buổi PT', 'Buổi lớp', 'Tổng lương', 'Thao tác']}
                        rows={list.data.data}
                        emptyMessage="Chưa có phiếu lương nào được duyệt."
                        renderRow={(slip) => (
                            <tr key={slip.payroll_id}>
                                <td>{slip.label}</td>
                                <td>{slip.work_days}/{slip.standard_days}</td>
                                <td>{slip.pt_count}</td>
                                <td>{slip.class_count}</td>
                                <td className="text-nowrap fw-bold">{formatMoney(slip.total)}</td>
                                <td className="text-end">
                                    <Button size="sm" variant="outline-primary" onClick={() => setViewing(slip)} aria-label={`Chi tiết lương tháng ${slip.label}`}>Chi tiết</Button>
                                </td>
                            </tr>
                        )}
                    />
                    <Pager meta={list.data.meta} noun="phiếu lương" onPage={list.goTo} />
                </>
            )}

            {viewing && (
                <PayslipModal
                    title={`Phiếu lương tháng ${viewing.label}`}
                    url={`/api/trainer/payslips/${viewing.payroll_id}`}
                    row={viewing}
                    standardDays={viewing.standard_days}
                    onClose={() => setViewing(null)}
                />
            )}
        </Card>
    );
}
