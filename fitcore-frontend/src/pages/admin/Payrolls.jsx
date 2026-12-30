import { useState } from 'react';
import { Button } from 'react-bootstrap';
import { Link, useNavigate } from 'react-router';
import { http } from '../../api/client';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import Flash from '../../components/Flash';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import Pager from '../../components/Pager';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import useFetch from '../../hooks/useFetch';
import usePagedList from '../../hooks/usePagedList';
import { formatMoney, todayIso } from '../../lib/format';

const SETTINGS = [
    ['base_salary', 'Lương cơ bản mỗi tháng'],
    ['allowance', 'Phụ cấp mỗi tháng'],
    ['pt_rate', 'Hoa hồng mỗi buổi PT'],
    ['attendance_bonus', 'Thưởng chuyên cần tối đa'],
    ['late_deduction', 'Giảm thưởng mỗi ngày muộn'],
];

/** Tháng liền trước: tháng đã kết thúc gần nhất nên duyệt được ngay. */
const previousMonth = () => {
    const [year, month] = todayIso().split('-').map(Number);

    return month === 1 ? `${year - 1}-12` : `${year}-${String(month - 1).padStart(2, '0')}`;
};

/** Gợi ý ngày công chuẩn: số ngày thứ Hai đến thứ Bảy của tháng. */
const workingDays = (value) => {
    const [year, month] = value.split('-').map(Number);
    const length = new Date(Date.UTC(year, month, 0)).getUTCDate();

    return Array.from({ length }, (_, index) => new Date(Date.UTC(year, month - 1, index + 1)).getUTCDay()).filter((weekday) => weekday !== 0).length;
};

export default function Payrolls() {
    const list = usePagedList('/api/admin/payrolls', {});
    const settings = useFetch('/api/admin/payroll-settings');
    const navigate = useNavigate();
    const [flash, setFlash] = useState(null);
    const [modal, setModal] = useState(null);

    const create = async (values) => {
        const { data } = await http.post('/api/admin/payrolls', values);
        navigate(`/admin/payrolls/${data.data.id}`);
    };

    const saveSettings = async (values) => {
        const { data } = await http.put('/api/admin/payroll-settings', values);
        settings.setData(data);
        setModal(null);
        setFlash({ variant: 'success', message: 'Đã lưu tham số lương. Bảng đã duyệt và buổi đã ghi giữ nguyên số cũ.' });
    };

    const error = list.error ?? settings.error;
    const current = settings.data?.data;

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card
                title="Bảng lương huấn luyện viên"
                actions={current && (
                    <div className="d-flex gap-2">
                        <Button size="sm" variant="outline-secondary" onClick={() => setModal('settings')}>Tham số lương</Button>
                        <Button size="sm" onClick={() => setModal('create')}>Lập bảng lương</Button>
                    </div>
                )}
            >
                {error && <ErrorState message={error} onRetry={() => { list.reload(); settings.reload(); }} />}
                {!error && !list.data && <LoadingState />}
                {!error && list.data && (
                    <>
                        <DataTable
                            headers={['Tháng', 'Ngày công chuẩn', 'Trạng thái', 'Tổng chi', 'Người duyệt', 'Thao tác']}
                            rows={list.data.data}
                            emptyMessage="Chưa có bảng lương nào."
                            renderRow={(payroll) => (
                                <tr key={payroll.id}>
                                    <td>{payroll.label}</td>
                                    <td>{payroll.standard_days}</td>
                                    <td><StatusBadge status={payroll.status} /></td>
                                    <td className="text-nowrap">{payroll.total === null ? '—' : formatMoney(payroll.total)}</td>
                                    <td>{payroll.approved_by ?? '—'}</td>
                                    <td className="text-end">
                                        <Link className="btn btn-sm btn-outline-primary" to={`/admin/payrolls/${payroll.id}`} aria-label={`Mở bảng lương ${payroll.label}`}>Mở</Link>
                                    </td>
                                </tr>
                            )}
                        />
                        <Pager meta={list.data.meta} noun="bảng lương" onPage={list.goTo} />
                    </>
                )}
            </Card>

            {modal === 'create' && (
                <FormModal title="Lập bảng lương" submitLabel="Lập bảng" initial={{ month: previousMonth(), standard_days: workingDays(previousMonth()) }} onSubmit={create} onClose={() => setModal(null)}>
                    {({ values, change, errors, setValues }) => (
                        <>
                            <FormField
                                type="month"
                                name="month"
                                label="Tháng"
                                value={values.month}
                                onChange={({ target }) => setValues({ month: target.value, standard_days: target.value ? workingDays(target.value) : values.standard_days })}
                                error={errors.month}
                            />
                            <FormField type="number" min={1} max={31} name="standard_days" label="Ngày công chuẩn của tháng" value={values.standard_days} onChange={change} error={errors.standard_days} />
                        </>
                    )}
                </FormModal>
            )}

            {modal === 'settings' && (
                <FormModal title="Tham số lương" initial={Object.fromEntries(SETTINGS.map(([name]) => [name, current[name]]))} onSubmit={saveSettings} onClose={() => setModal(null)}>
                    {({ values, change, errors }) => (
                        <>
                            {SETTINGS.map(([name, label]) => (
                                <FormField key={name} type="number" min={0} step={1000} name={name} label={`${label} (đ)`} value={values[name]} onChange={change} error={errors[name]} />
                            ))}
                            <p className="small text-secondary mb-0">
                                Đơn giá dạy lớp đặt riêng cho từng bộ môn ở trang <Link to="/admin/classes">Bộ môn</Link>.
                            </p>
                        </>
                    )}
                </FormModal>
            )}
        </>
    );
}
