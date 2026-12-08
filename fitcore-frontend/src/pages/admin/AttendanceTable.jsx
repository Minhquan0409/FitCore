import { useState } from 'react';
import { Button } from 'react-bootstrap';
import { Link } from 'react-router';
import { http, parseError } from '../../api/client';
import DataTable from '../../components/DataTable';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import StatusBadge from '../../components/StatusBadge';
import { formatDateTime, formatDuration } from '../../lib/format';

/** Bảng lượt điểm danh kèm thao tác; onDone nhận thông báo để nơi gọi tải lại. */
export default function AttendanceTable({ rows, showMember = false, emptyMessage, onDone }) {
    const headers = [...(showMember ? ['Hội viên'] : []), 'Giờ vào', 'Giờ ra', 'Thời lượng', 'Trạng thái', 'Người ghi', 'Thao tác'];

    return (
        <DataTable
            headers={headers}
            rows={rows}
            emptyMessage={emptyMessage}
            renderRow={(attendance) => (
                <tr key={attendance.id}>
                    {showMember && (
                        <td className="text-nowrap">
                            <Link to={`/admin/members/${attendance.member.id}`}>{attendance.member.name}</Link>
                            <div className="small text-secondary">{attendance.member.member_code}</div>
                        </td>
                    )}
                    <td className="text-nowrap">{formatDateTime(attendance.checked_in_at)}</td>
                    <td className="text-nowrap">{formatDateTime(attendance.checked_out_at)}</td>
                    <td className="text-nowrap">{formatDuration(attendance.duration_minutes)}</td>
                    <td>
                        <StatusBadge status={attendance.state} />
                        {attendance.correction && (
                            <div className="small text-secondary">
                                {attendance.correction.by} sửa {formatDateTime(attendance.correction.at)}: {attendance.correction.reason}
                            </div>
                        )}
                    </td>
                    <td>{attendance.recorded_by}</td>
                    <td className="text-end"><AttendanceActions attendance={attendance} onDone={onDone} /></td>
                </tr>
            )}
        />
    );
}

function AttendanceActions({ attendance, onDone }) {
    const [editing, setEditing] = useState(false);
    const [loading, setLoading] = useState(false);
    const { name, member_code: code } = attendance.member;
    const open = attendance.checked_out_at === null;
    const correctLabel = open ? 'Nhập giờ ra' : 'Sửa giờ ra';

    const checkOut = async () => {
        setLoading(true);
        let flash = { variant: 'success', message: `Đã check-out ${name}.` };

        try {
            await http.post(`/api/admin/attendances/${attendance.id}/check-out`);
        } catch (failure) {
            const { message, fields } = parseError(failure);
            flash = { variant: 'danger', message: fields.attendance ?? message };
        }

        await onDone(flash);
        setLoading(false);
    };

    const correct = async (values) => {
        await http.patch(`/api/admin/attendances/${attendance.id}`, values);
        setEditing(false);
        await onDone({ variant: 'success', message: `Đã lưu giờ ra của ${name}.` });
    };

    return (
        <span className="d-inline-flex gap-2 text-nowrap">
            {attendance.state.value === 'inside' && (
                <Button size="sm" variant="outline-success" disabled={loading} onClick={checkOut} aria-label={`Check-out ${code}`}>Check-out</Button>
            )}
            <Button size="sm" variant="outline-secondary" onClick={() => setEditing(true)} aria-label={`${correctLabel} ${code}`}>{correctLabel}</Button>

            {editing && (
                <FormModal
                    title={`${correctLabel}: ${name}`}
                    // Máy chủ trả giờ theo múi giờ ứng dụng nên cắt chuỗi là đúng giá trị của ô nhập.
                    initial={{ checked_out_at: attendance.checked_out_at?.slice(0, 16) ?? '', reason: '' }}
                    onSubmit={correct}
                    onClose={() => setEditing(false)}
                >
                    {({ values, change, errors }) => (
                        <>
                            <p className="small text-secondary">Giờ vào: {formatDateTime(attendance.checked_in_at)}. Thay đổi được lưu vết cùng tên người sửa.</p>
                            <FormField type="datetime-local" name="checked_out_at" label="Giờ ra" value={values.checked_out_at} onChange={change} error={errors.checked_out_at} />
                            <FormField name="reason" label="Lý do" value={values.reason} onChange={change} error={errors.reason} maxLength={200} />
                        </>
                    )}
                </FormModal>
            )}
        </span>
    );
}
