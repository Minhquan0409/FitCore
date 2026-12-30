import { useState } from 'react';
import { Alert, Button, Col, Row } from 'react-bootstrap';
import { http, parseError } from '../api/client';
import useFetch from '../hooks/useFetch';
import { formatDate, todayIso } from '../lib/format';
import Card from './Card';
import FormField from './FormField';
import { ErrorState, LoadingState } from './States';

const DAYS = [[1, 'T2'], [2, 'T3'], [3, 'T4'], [4, 'T5'], [5, 'T6'], [6, 'T7'], [7, 'CN']];

/** Lịch PT cố định: khung đang áp dụng, yêu cầu chờ duyệt và biểu mẫu xin khung giờ. */
export default function MyFixedSchedule({ onFlash }) {
    const schedule = useFetch('/api/my/pt-schedule');
    const meta = useFetch('/api/meta');
    const [editing, setEditing] = useState(false);
    const data = schedule.data?.data;

    const withdraw = async () => {
        try {
            await http.post(`/api/my/pt-schedule/${data.pending.id}/withdraw`);
            onFlash({ variant: 'success', message: 'Đã rút yêu cầu.' });
        } catch (error) {
            const { message, fields } = parseError(error);
            onFlash({ variant: 'danger', message: Object.values(fields)[0] ?? message });
        }

        await schedule.reload();
    };

    const sent = async () => {
        setEditing(false);
        onFlash({ variant: 'success', message: 'Đã gửi yêu cầu. Bạn sẽ nhận thông báo khi được duyệt.' });
        await schedule.reload();
    };

    return (
        <Card title="Lịch cố định">
            {schedule.error && <ErrorState message={schedule.error} onRetry={schedule.reload} />}
            {!schedule.error && !data && <LoadingState />}
            {data && (
                <>
                    <p className="mb-1">
                        {data.current
                            ? <>Đang áp dụng: <strong>{data.current.summary}</strong> với {data.current.trainer_name}.</>
                            : 'Bạn chưa có lịch cố định.'}
                    </p>

                    {data.pending && (
                        <Alert variant="warning" className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-0">
                            <span>Chờ duyệt: {data.pending.summary}, từ {formatDate(data.pending.starts_on)}.</span>
                            <Button size="sm" variant="outline-dark" onClick={withdraw}>Rút yêu cầu</Button>
                        </Alert>
                    )}
                    {data.rejected && <Alert variant="danger" className="mb-2">Yêu cầu {data.rejected.summary} bị từ chối: {data.rejected.reject_reason}</Alert>}

                    {!data.pending && !data.trainer_name && <p className="small text-secondary mb-0">Bạn cần được phân công huấn luyện viên trước khi xin lịch.</p>}
                    {!data.pending && data.trainer_name && !editing && (
                        <Button size="sm" className="mt-2" onClick={() => setEditing(true)}>{data.current ? 'Xin đổi khung giờ' : 'Xin lịch cố định'}</Button>
                    )}
                    {!data.pending && data.trainer_name && editing && (
                        <ScheduleForm
                            trainer={data.trainer_name}
                            perWeek={data.days_per_week}
                            durations={meta.data?.pt_durations ?? []}
                            current={data.current}
                            onSent={sent}
                            onCancel={() => setEditing(false)}
                        />
                    )}
                </>
            )}
        </Card>
    );
}

function ScheduleForm({ trainer, perWeek, durations, current, onSent, onCancel }) {
    const [values, setValues] = useState({
        weekdays: current?.weekdays ?? [],
        start_time: current?.start_time ?? '',
        duration_minutes: String(current?.duration_minutes ?? 60),
        starts_on: todayIso(),
        note: '',
    });
    const [errors, setErrors] = useState({});
    const [failure, setFailure] = useState(null);
    const [preview, setPreview] = useState(null);
    const [busy, setBusy] = useState(false);

    // Đổi khung giờ thì kết quả kiểm tra cũ không còn đúng.
    const set = (name, value) => {
        setPreview(null);
        setValues((old) => ({ ...old, [name]: value }));
    };
    const change = (event) => set(event.target.name, event.target.value);
    const toggle = (day) => set('weekdays', values.weekdays.includes(day) ? values.weekdays.filter((item) => item !== day) : [...values.weekdays, day]);

    const send = async (action) => {
        setBusy(true);
        setErrors({});
        setFailure(null);

        try {
            await action();
        } catch (error) {
            const { message, fields } = parseError(error);
            setErrors(fields);
            setFailure(Object.values(fields)[0] ?? message);
        }

        setBusy(false);
    };

    const check = () => send(async () => {
        const { data } = await http.post('/api/my/pt-schedule/preview', values);
        setPreview(data.data);
    });

    const submit = (event) => {
        event.preventDefault();
        send(async () => {
            await http.post('/api/my/pt-schedule', values);
            await onSent();
        });
    };

    return (
        <form onSubmit={submit} noValidate className="mt-3">
            {failure && <Alert variant="danger">{failure}</Alert>}
            <p className="small text-secondary">Huấn luyện viên: {trainer}. Chọn đúng {perWeek} ngày trong tuần.</p>
            <div className="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Các thứ trong tuần">
                {DAYS.map(([day, label]) => {
                    const active = values.weekdays.includes(day);

                    return (
                        <Button key={day} variant={active ? 'primary' : 'outline-secondary'} aria-pressed={active} disabled={!active && values.weekdays.length >= perWeek} onClick={() => toggle(day)}>
                            {label}
                        </Button>
                    );
                })}
            </div>
            <Row>
                <Col sm={4}><FormField type="time" name="start_time" label="Giờ tập" value={values.start_time} onChange={change} error={errors.start_time} /></Col>
                <Col sm={4}>
                    <FormField as="select" name="duration_minutes" label="Thời lượng" value={values.duration_minutes} onChange={change} error={errors.duration_minutes}>
                        {durations.map((minutes) => <option key={minutes} value={minutes}>{minutes} phút</option>)}
                    </FormField>
                </Col>
                <Col sm={4}><FormField type="date" name="starts_on" label="Áp dụng từ ngày" value={values.starts_on} onChange={change} error={errors.starts_on} /></Col>
            </Row>
            <FormField name="note" label="Ghi chú (không bắt buộc)" value={values.note} onChange={change} error={errors.note} maxLength={255} />

            {preview && <PreviewResult preview={preview} />}

            <div className="d-flex flex-wrap gap-2">
                <Button variant="outline-primary" onClick={check} disabled={busy}>Kiểm tra HLV rảnh</Button>
                <Button type="submit" disabled={busy || !preview?.count}>Gửi yêu cầu</Button>
                <Button variant="outline-secondary" onClick={onCancel} disabled={busy}>Đóng</Button>
            </div>
        </form>
    );
}

/** Kết quả xem trước; dùng cho cả hội viên và Admin. */
export function PreviewResult({ preview }) {
    return (
        <Alert variant={preview.count ? 'info' : 'danger'}>
            {preview.count
                ? `Xếp được ${preview.count} buổi, từ ${formatDate(preview.first)} đến ${formatDate(preview.last)}.`
                : 'Không xếp được buổi nào: hết buổi còn lại hoặc khung giờ này đã kín.'}
            {preview.conflicts.length > 0 && (
                <ul className="mb-0 mt-2 small">
                    {preview.conflicts.map((item) => <li key={item.date}>Bỏ qua {formatDate(item.date)}: {item.reason}</li>)}
                </ul>
            )}
        </Alert>
    );
}
