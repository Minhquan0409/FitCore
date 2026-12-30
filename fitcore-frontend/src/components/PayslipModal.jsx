import { Modal, Table } from 'react-bootstrap';
import useFetch from '../hooks/useFetch';
import { formatDateTime, formatMoney } from '../lib/format';
import DataTable from './DataTable';
import { ErrorState, LoadingState } from './States';

/** Phiếu lương của một người trong một kỳ: từng khoản và các buổi làm nên khoản đó. */
export default function PayslipModal({ title, url, row, standardDays, onClose }) {
    const lines = useFetch(url);
    const items = [
        [`Lương theo công (${formatMoney(row.base_salary)} × ${row.work_days ?? 'chưa chấm'}/${standardDays} ngày)`, row.salary_by_days],
        ['Phụ cấp', row.allowance],
        [`Hoa hồng PT (${row.pt_count} buổi)`, row.pt_amount],
        [`Tiền dạy lớp (${row.class_count} buổi)`, row.teaching_amount],
        [`Thưởng đúng giờ lớp (${row.on_time_count} buổi)`, row.on_time_amount],
        [`Thưởng chuyên cần (muộn ${row.late_days}, vắng ${row.absent_days})`, row.attendance_bonus],
        ...(row.deduction_amount ? [['Trừ buổi PT đã hoàn', -row.deduction_amount]] : []),
    ];
    const data = lines.data?.data;

    return (
        <Modal show onHide={onClose} centered size="lg" scrollable>
            <Modal.Header closeButton closeLabel="Đóng">
                <Modal.Title as="h2" className="h5">{title}</Modal.Title>
            </Modal.Header>
            <Modal.Body>
                <Table size="sm" className="mb-4">
                    <tbody>
                        {items.map(([label, amount]) => (
                            <tr key={label}>
                                <td>{label}</td>
                                <td className="text-end text-nowrap">{formatMoney(amount)}</td>
                            </tr>
                        ))}
                        <tr className="fw-bold">
                            <td>Tổng lương</td>
                            <td className="text-end text-nowrap">{formatMoney(row.total)}</td>
                        </tr>
                    </tbody>
                </Table>

                {lines.error && <ErrorState message={lines.error} onRetry={lines.reload} />}
                {!lines.error && !data && <LoadingState />}
                {data && (
                    <>
                        <h3 className="h6">Buổi PT</h3>
                        <DataTable
                            headers={['Thời gian', 'Hội viên', 'Gói', 'Hoa hồng']}
                            rows={data.pt_sessions}
                            emptyMessage="Không có buổi PT."
                            renderRow={(item) => (
                                <tr key={item.id}>
                                    <td className="text-nowrap">{formatDateTime(item.at)}</td>
                                    <td>{item.member}{item.missed && <div className="small text-secondary">Vắng, đã trừ buổi</div>}</td>
                                    <td>{item.plan_name}</td>
                                    <td className="text-end text-nowrap">{formatMoney(item.amount)}</td>
                                </tr>
                            )}
                        />
                        <h3 className="h6 mt-4">Buổi dạy lớp</h3>
                        <DataTable
                            headers={['Thời gian', 'Bộ môn', 'Tiền dạy', 'Thưởng đúng giờ']}
                            rows={data.class_sessions}
                            emptyMessage="Không có buổi lớp."
                            renderRow={(item) => (
                                <tr key={item.id}>
                                    <td className="text-nowrap">{formatDateTime(item.at)}</td>
                                    <td>{item.name}</td>
                                    <td className="text-end text-nowrap">{formatMoney(item.teaching_fee)}</td>
                                    <td className="text-end text-nowrap">{item.late ? 'Đến muộn' : formatMoney(item.on_time_bonus)}</td>
                                </tr>
                            )}
                        />
                        {data.deductions.length > 0 && (
                            <>
                                <h3 className="h6 mt-4">Buổi PT đã trả bị hoàn lại</h3>
                                <DataTable
                                    headers={['Thời gian', 'Hội viên', 'Lý do', 'Trừ']}
                                    rows={data.deductions}
                                    renderRow={(item) => (
                                        <tr key={item.id}>
                                            <td className="text-nowrap">{formatDateTime(item.at)}</td>
                                            <td>{item.member}</td>
                                            <td>{item.reason}</td>
                                            <td className="text-end text-nowrap">{formatMoney(item.amount)}</td>
                                        </tr>
                                    )}
                                />
                            </>
                        )}
                    </>
                )}
            </Modal.Body>
        </Modal>
    );
}
