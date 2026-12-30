import { useState } from 'react';
import { Alert, Button } from 'react-bootstrap';
import { Link, useParams } from 'react-router';
import { http, parseError } from '../../api/client';
import Card from '../../components/Card';
import ConfirmModal from '../../components/ConfirmModal';
import DataTable from '../../components/DataTable';
import Flash from '../../components/Flash';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import PayslipModal from '../../components/PayslipModal';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import useFetch from '../../hooks/useFetch';
import { formatMoney } from '../../lib/format';

/** Một bảng lương: Admin xem từng khoản và duyệt; ngày công lấy từ bảng chấm công. Bảng đã duyệt chỉ xem. */
export default function PayrollDetail() {
    const { id } = useParams();
    const url = `/api/admin/payrolls/${id}`;
    const sheet = useFetch(url);
    const [flash, setFlash] = useState(null);
    const [viewing, setViewing] = useState(null);
    // 'days' | 'approve' | null
    const [modal, setModal] = useState(null);

    if (sheet.error) {
        return <ErrorState message={sheet.error} onRetry={sheet.reload} />;
    }

    if (!sheet.data) {
        return <LoadingState />;
    }

    const { data: payroll, rows, total, warnings } = sheet.data;
    const draft = payroll.status.value === 'draft';

    const saveDays = async (values) => {
        const { data } = await http.patch(url, values);
        sheet.setData(data);
        setModal(null);
    };

    const approve = async () => {
        try {
            const { data } = await http.post(`${url}/approve`, { expected_total: total });
            sheet.setData(data);
            setFlash({ variant: 'success', message: `Đã duyệt bảng lương ${payroll.label}. Huấn luyện viên xem được phiếu của mình.` });
        } catch (error) {
            const { message, fields } = parseError(error);
            setFlash({ variant: 'danger', message: fields.payroll ?? message });
            sheet.reload();
        }

        setModal(null);
    };

    return (
        <>
            <p><Link to="/admin/payrolls">← Danh sách bảng lương</Link></p>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card
                title={`Bảng lương ${payroll.label}`}
                actions={draft && (
                    <div className="d-flex gap-2">
                        <Button size="sm" variant="outline-secondary" onClick={() => setModal('days')}>Sửa ngày công chuẩn</Button>
                        <Button size="sm" onClick={() => setModal('approve')} disabled={!payroll.ended}>Duyệt bảng lương</Button>
                    </div>
                )}
            >
                <p className="d-flex flex-wrap align-items-center gap-3">
                    <StatusBadge status={payroll.status} />
                    <span>Ngày công chuẩn: {payroll.standard_days}</span>
                    <span>Tổng chi: <strong>{formatMoney(total)}</strong></span>
                    {payroll.approved_by && <span className="text-secondary">Duyệt bởi {payroll.approved_by}</span>}
                    <Link to={`/admin/trainer-attendance?month=${payroll.month}`}>Bảng chấm công tháng {payroll.label}</Link>
                </p>
                {draft && !payroll.ended && <Alert variant="info">Tháng chưa kết thúc nên số liệu còn thay đổi và chưa duyệt được.</Alert>}
                {warnings.map((warning) => <Alert key={warning} variant="warning">{warning}</Alert>)}

                <DataTable
                    headers={['Huấn luyện viên', 'Công / muộn / vắng', 'Lương theo công', 'Phụ cấp', 'Hoa hồng PT', 'Dạy lớp', 'Chuyên cần', 'Trừ', 'Tổng lương', 'Thao tác']}
                    rows={rows}
                    emptyMessage="Kỳ này không có huấn luyện viên nào."
                    renderRow={(row) => (
                        <tr key={row.trainer_id}>
                            <td className="text-nowrap">{row.name}<div className="small text-secondary">{row.trainer_code}</div></td>
                            <td className="text-nowrap">
                                {row.work_days === null ? 'Chưa chấm' : `${row.work_days} / ${row.late_days} / ${row.absent_days}`}
                                {row.missing_days > 0 && <div className="small text-danger">Thiếu {row.missing_days} ngày</div>}
                            </td>
                            <td className="text-nowrap">
                                {formatMoney(row.salary_by_days)}
                                <div className="small text-secondary">
                                    {formatMoney(row.base_salary)} × {row.work_days === null ? '?' : Math.min(row.work_days, payroll.standard_days)}/{payroll.standard_days}
                                </div>
                            </td>
                            <td className="text-nowrap">{formatMoney(row.allowance)}</td>
                            <td className="text-nowrap">{formatMoney(row.pt_amount)}<div className="small text-secondary">{row.pt_count} buổi</div></td>
                            <td className="text-nowrap">{formatMoney(row.teaching_amount + row.on_time_amount)}<div className="small text-secondary">{row.class_count} buổi</div></td>
                            <td className="text-nowrap">{formatMoney(row.attendance_bonus)}</td>
                            <td className="text-nowrap">{row.deduction_amount ? formatMoney(-row.deduction_amount) : '—'}</td>
                            <td className="text-nowrap fw-bold">{formatMoney(row.total)}</td>
                            <td className="text-end text-nowrap">
                                <Button size="sm" variant="outline-primary" onClick={() => setViewing(row)} aria-label={`Chi tiết lương ${row.name}`}>Chi tiết</Button>
                            </td>
                        </tr>
                    )}
                />
            </Card>

            {modal === 'days' && (
                <FormModal title="Ngày công chuẩn" initial={{ standard_days: payroll.standard_days }} onSubmit={saveDays} onClose={() => setModal(null)}>
                    {({ values, change, errors }) => (
                        <FormField type="number" min={1} max={31} name="standard_days" label="Ngày công chuẩn của tháng" value={values.standard_days} onChange={change} error={errors.standard_days} />
                    )}
                </FormModal>
            )}

            {modal === 'approve' && (
                <ConfirmModal show title="Duyệt bảng lương" confirmLabel="Duyệt" onConfirm={approve} onClose={() => setModal(null)}>
                    Duyệt bảng lương {payroll.label} với tổng chi {formatMoney(total)}? Sau khi duyệt không sửa được.
                </ConfirmModal>
            )}

            {viewing && (
                <PayslipModal
                    title={`${viewing.name} · tháng ${payroll.label}`}
                    url={`${url}/items/${viewing.trainer_id}`}
                    row={viewing}
                    standardDays={payroll.standard_days}
                    onClose={() => setViewing(null)}
                />
            )}
        </>
    );
}
