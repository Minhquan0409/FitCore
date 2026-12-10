import { Button } from 'react-bootstrap';
import { http } from '../../api/client';
import { todayIso } from '../../lib/browser';
import FormField from '../FormField';
import FormModal from '../FormModal';
import { ErrorState, LoadingState } from '../States';

/** Thêm (plan = null) hoặc sửa một kế hoạch cùng các dòng của nó. Chỉ mount khi đang mở. */
export default function PlanEditor({ kind, memberId, plan, onSaved, onClose }) {
    const lookups = kind.useLookups(plan);
    const initial = {
        title: plan?.title ?? '',
        goal: plan?.goal ?? '',
        start_date: plan?.start_date ?? todayIso(),
        end_date: plan?.end_date ?? '',
        [kind.rowsKey]: plan ? kind.rowsOf(plan).map(kind.toRow) : [kind.blankRow()],
    };

    const submit = async (values) => {
        const { data } = plan
            ? await http.put(kind.saveUrl(plan), values)
            : await http.post(kind.listUrl(memberId), values);
        onSaved(data.data);
    };

    return (
        <FormModal title={plan ? `Sửa ${kind.noun}` : `Tạo ${kind.noun}`} size="xl" initial={initial} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors, setValues }) => {
                const rows = values[kind.rowsKey];
                const setRows = (next) => setValues((current) => ({ ...current, [kind.rowsKey]: next }));
                const update = (index, field, value) => setRows(rows.map((row, at) => (at === index ? { ...row, [field]: value } : row)));
                const Row = kind.Row;

                return (
                    <>
                        {plan && <p className="small text-secondary">Kế hoạch mới tạo ở trạng thái bản nháp; áp dụng cho hội viên bằng nút &quot;Áp dụng&quot; trong danh sách.</p>}
                        <FormField name="title" label="Tên kế hoạch" value={values.title} onChange={change} error={errors.title} maxLength={255} />
                        <FormField name="goal" label="Mục tiêu (không bắt buộc)" value={values.goal} onChange={change} error={errors.goal} maxLength={255} />
                        <div className="row">
                            <div className="col-sm-6"><FormField type="date" name="start_date" label="Ngày bắt đầu" value={values.start_date} onChange={change} error={errors.start_date} /></div>
                            <div className="col-sm-6"><FormField type="date" name="end_date" label="Ngày kết thúc (không bắt buộc)" value={values.end_date} onChange={change} error={errors.end_date} /></div>
                        </div>

                        <h3 className="h6 mt-2">Danh sách {kind.rowLabel}</h3>
                        {errors[kind.rowsKey] && <p className="text-danger small">{errors[kind.rowsKey]}</p>}
                        {lookups.error && <ErrorState message={lookups.error} onRetry={lookups.reload} />}
                        {lookups.loading && <LoadingState />}
                        {!lookups.error && !lookups.loading && rows.map((row, index) => (
                            <div key={row.id ?? `new-${index}`} className="border rounded p-3 mb-2">
                                <div className="d-flex justify-content-between align-items-center mb-2">
                                    <strong className="small">{kind.rowLabel[0].toUpperCase() + kind.rowLabel.slice(1)} {index + 1}</strong>
                                    <Button size="sm" variant="outline-danger" disabled={rows.length === 1} onClick={() => setRows(rows.filter((_, at) => at !== index))} aria-label={`Xóa ${kind.rowLabel} ${index + 1}`}>Xóa</Button>
                                </div>
                                <Row row={row} index={index} update={update} errors={errors} lookups={lookups} />
                            </div>
                        ))}
                        <Button size="sm" variant="outline-secondary" onClick={() => setRows([...rows, kind.blankRow()])}>{kind.addRowLabel}</Button>
                    </>
                );
            }}
        </FormModal>
    );
}
