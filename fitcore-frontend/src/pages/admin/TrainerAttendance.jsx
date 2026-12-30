import { useState } from 'react';
import { Alert, Button, Table } from 'react-bootstrap';
import { useSearchParams } from 'react-router';
import { http, parseError } from '../../api/client';
import Card from '../../components/Card';
import ConfirmModal from '../../components/ConfirmModal';
import Flash from '../../components/Flash';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import { ErrorState, LoadingState } from '../../components/States';
import useFetch from '../../hooks/useFetch';
import { formatDate, todayIso } from '../../lib/format';

const URL = '/api/admin/trainer-attendances';
const TOTALS = [['work_days', 'Công'], ['late_days', 'Muộn'], ['absent_days', 'Vắng'], ['missing_days', 'Chưa chấm']];

/** "2026-01" lùi một tháng → "2025-12". */
const shiftMonth = (month, step) => {
    const [year, number] = month.split('-').map(Number);
    const index = year * 12 + number - 1 + step;

    return `${Math.floor(index / 12)}-${String((index % 12) + 1).padStart(2, '0')}`;
};

/** Bảng chấm công tháng: hàng là huấn luyện viên, cột là ngày. Bảng lương đếm công từ đây. */
export default function TrainerAttendance() {
    const [search, setSearch] = useSearchParams();
    const thisMonth = todayIso().slice(0, 7);
    const month = search.get('month') ?? thisMonth;
    const sheet = useFetch(URL, { month });
    const [flash, setFlash] = useState(null);
    const [cell, setCell] = useState(null);
    const [day, setDay] = useState(null);

    if (sheet.error) {
        return <ErrorState message={sheet.error} onRetry={sheet.reload} />;
    }

    if (!sheet.data) {
        return <LoadingState />;
    }

    const grid = sheet.data.data;
    const statuses = Object.fromEntries(grid.statuses.map((status) => [status.value, status]));
    const editable = (date) => !grid.locked && !date.future;
    const label = `${grid.month.slice(5)}/${grid.month.slice(0, 4)}`;

    const save = async (values) => {
        const { data } = await http.put(`${URL}/${cell.trainer.id}`, {
            date: cell.date,
            status: values.status || null,
            check_in: values.check_in || null,
            note: values.note || null,
        });
        sheet.setData(data);
        setCell(null);
    };

    const markDay = async () => {
        try {
            const { data } = await http.post(`${URL}/mark-day`, { date: day });
            sheet.setData(data);
            setFlash({ variant: 'success', message: `Đã chấm đúng giờ cho những người chưa được chấm ngày ${formatDate(day)}.` });
        } catch (error) {
            const { message, fields } = parseError(error);
            setFlash({ variant: 'danger', message: fields.date ?? message });
        }

        setDay(null);
    };

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card
                title={`Bảng chấm công tháng ${label}`}
                actions={(
                    <div className="d-flex gap-2">
                        <Button size="sm" variant="outline-secondary" onClick={() => setSearch({ month: shiftMonth(grid.month, -1) })}>← Tháng trước</Button>
                        <Button size="sm" variant="outline-secondary" onClick={() => setSearch({ month: shiftMonth(grid.month, 1) })} disabled={grid.month >= thisMonth}>Tháng sau →</Button>
                    </div>
                )}
            >
                {grid.locked && <Alert variant="info">Lương tháng này đã duyệt nên bảng chấm công chỉ xem.</Alert>}
                <ul className="list-inline small mb-3">
                    {grid.statuses.map((status) => (
                        <li key={status.value} className="list-inline-item me-3">
                            <span className={`badge text-bg-${status.color} me-1`}>{status.symbol}</span>
                            {status.label}
                        </li>
                    ))}
                </ul>
                <p className="small text-secondary">
                    Bấm một ô để chấm hoặc sửa; bấm số ngày để chấm đúng giờ cho cả ngày. Đến sau {grid.late_after} là đi muộn.
                </p>

                {grid.trainers.length === 0 ? <p className="text-secondary mb-0">Chưa có huấn luyện viên nào.</p> : (
                    <Table responsive bordered size="sm" className="fc-timesheet align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col" className="fc-timesheet-name">Huấn luyện viên</th>
                                {grid.days.map((date) => (
                                    <th scope="col" key={date.date} className={date.sunday ? 'fc-sunday' : undefined}>
                                        {editable(date)
                                            ? <button type="button" className="btn btn-link btn-sm p-0 fw-bold" onClick={() => setDay(date.date)} aria-label={`Chấm cả ngày ${formatDate(date.date)}`}>{date.day}</button>
                                            : date.day}
                                    </th>
                                ))}
                                {TOTALS.map(([key, title]) => <th scope="col" key={key} className="text-nowrap">{title}</th>)}
                            </tr>
                        </thead>
                        <tbody>
                            {grid.trainers.map((trainer) => (
                                <tr key={trainer.id}>
                                    <th scope="row" className="fc-timesheet-name">
                                        {trainer.name}
                                        <div className="small fw-normal text-secondary">{trainer.trainer_code}</div>
                                    </th>
                                    {grid.days.map((date) => {
                                        const record = trainer.records[date.date];
                                        const status = record && statuses[record.status];
                                        const badge = <span className={status ? `badge text-bg-${status.color}` : 'text-secondary'}>{status?.symbol ?? (date.future ? '' : '·')}</span>;

                                        return (
                                            <td key={date.date} className={date.sunday ? 'fc-sunday' : undefined}>
                                                {editable(date) ? (
                                                    <button
                                                        type="button"
                                                        className="fc-timesheet-cell"
                                                        onClick={() => setCell({ trainer, date: date.date, record })}
                                                        aria-label={`${trainer.name} ngày ${formatDate(date.date)}: ${status?.label ?? 'chưa chấm'}`}
                                                    >
                                                        {badge}
                                                    </button>
                                                ) : status && <span title={status.label}>{badge}</span>}
                                            </td>
                                        );
                                    })}
                                    {TOTALS.map(([key]) => <td key={key} className="fw-bold">{trainer[key]}</td>)}
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>

            {cell && (
                <FormModal
                    title={`${cell.trainer.name} · ${formatDate(cell.date)}`}
                    initial={{ status: cell.record?.status ?? 'present', check_in: cell.record?.check_in ?? '', note: cell.record?.note ?? '' }}
                    onSubmit={save}
                    onClose={() => setCell(null)}
                >
                    {({ values, change, errors }) => (
                        <>
                            <FormField as="select" name="status" label="Tình trạng" value={values.status} onChange={change} error={errors.status ?? errors.date}>
                                <option value="">Chưa chấm (xóa ô này)</option>
                                {grid.statuses.map((status) => <option key={status.value} value={status.value}>{status.label}</option>)}
                            </FormField>
                            {['present', 'late'].includes(values.status) && (
                                <>
                                    <FormField type="time" name="check_in" label="Giờ vào (không bắt buộc)" value={values.check_in} onChange={change} error={errors.check_in} />
                                    <p className="small text-secondary">Có giờ vào thì đúng giờ hay đi muộn được tính theo giờ đó.</p>
                                </>
                            )}
                            <FormField name="note" label="Ghi chú" maxLength={255} value={values.note} onChange={change} error={errors.note} />
                        </>
                    )}
                </FormModal>
            )}

            {day && (
                <ConfirmModal show title="Chấm cả ngày" confirmLabel="Chấm đúng giờ" onConfirm={markDay} onClose={() => setDay(null)}>
                    Chấm đúng giờ ngày {formatDate(day)} cho mọi huấn luyện viên chưa được chấm? Ô đã chấm giữ nguyên.
                </ConfirmModal>
            )}
        </>
    );
}
