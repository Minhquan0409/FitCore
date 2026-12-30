import { useState } from 'react';
import { Button } from 'react-bootstrap';
import { http, parseError } from '../api/client';
import usePagedList from '../hooks/usePagedList';
import { formatSessionTime } from '../lib/format';
import Card from './Card';
import ConfirmModal from './ConfirmModal';
import DataTable from './DataTable';
import Pager from './Pager';
import { ErrorState, LoadingState } from './States';
import StatusBadge from './StatusBadge';
import TodayBadge from './TodayBadge';

/** Lịch hẹn PT của chính hội viên: buổi sắp tới (báo nghỉ được) và lịch sử. */
export default function MyPtAppointments({ version, onChanged, onFlash }) {
    const upcoming = usePagedList('/api/my/pt-appointments', { scope: 'upcoming', version });
    const history = usePagedList('/api/my/pt-appointments', { scope: 'history', version });
    const [reporting, setReporting] = useState(null);
    const notice = upcoming.data?.notice_hours;

    const report = async () => {
        const deducts = reporting.report_deducts;

        try {
            const { data } = await http.post(`/api/my/pt-appointments/${reporting.id}/report-absence`);
            onFlash({
                variant: 'success',
                message: data.data.status.value === 'absent'
                    ? 'Đã ghi báo nghỉ. Do báo trễ nên buổi này bị trừ.'
                    : 'Đã ghi báo nghỉ, bạn không bị trừ buổi. Phòng tập sẽ sắp xếp buổi dạy bù.',
            });
        } catch (error) {
            const { message, fields } = parseError(error);
            onFlash({ variant: 'danger', message: Object.values(fields)[0] ?? message });
        }

        setReporting(null);
        await Promise.all([upcoming.reload(), history.reload()]);

        if (deducts) {
            onChanged();
        }
    };

    return (
        <>
            <Card title="Buổi sắp tới">
                {notice && <p className="small text-secondary">Báo nghỉ khi còn hơn {notice} tiếng thì được dạy bù. Từ {notice} tiếng trở xuống hoặc vắng không báo thì bị trừ 1 buổi.</p>}
                <Appointments list={upcoming} emptyMessage="Bạn chưa có buổi PT nào sắp tới.">
                    {(appointment) => appointment.can_report_absence && (
                        <Button size="sm" variant="outline-secondary" className="text-nowrap" onClick={() => setReporting(appointment)} aria-label={`Báo nghỉ ${formatSessionTime(appointment.starts_at, appointment.ends_at)}`}>
                            Báo nghỉ
                        </Button>
                    )}
                </Appointments>
            </Card>

            <Card title="Lịch sử lịch hẹn">
                <Appointments list={history} emptyMessage="Chưa có lịch hẹn nào đã qua." />
            </Card>

            {reporting && (
                <ConfirmModal show title="Báo nghỉ buổi PT" confirmLabel={reporting.report_deducts ? 'Vẫn báo nghỉ' : 'Báo nghỉ'} onConfirm={report} onClose={() => setReporting(null)}>
                    <p className="mb-1">{formatSessionTime(reporting.starts_at, reporting.ends_at)} với {reporting.trainer_name}</p>
                    <p className={`mb-0 small ${reporting.report_deducts ? 'text-danger' : 'text-secondary'}`}>
                        {reporting.report_deducts
                            ? `Còn từ ${notice} tiếng trở xuống nên bạn sẽ bị trừ 1 buổi.`
                            : 'Bạn không bị trừ buổi và sẽ được sắp xếp buổi dạy bù.'}
                    </p>
                </ConfirmModal>
            )}
        </>
    );
}

/** Bảng lịch hẹn; children (nếu có) dựng ô thao tác cho từng dòng. */
function Appointments({ list, emptyMessage, children }) {
    if (list.error) {
        return <ErrorState message={list.error} onRetry={list.reload} />;
    }

    if (!list.data) {
        return <LoadingState />;
    }

    return (
        <>
            <DataTable
                headers={['Thời gian', 'Huấn luyện viên', 'Trạng thái', ...(children ? ['Thao tác'] : [])]}
                rows={list.data.data}
                emptyMessage={emptyMessage}
                renderRow={(appointment) => (
                    <tr key={appointment.id}>
                        <td className="text-nowrap">
                            {formatSessionTime(appointment.starts_at, appointment.ends_at)}<TodayBadge at={appointment.starts_at} />
                            {appointment.is_makeup && <div className="small text-secondary">Buổi dạy bù</div>}
                        </td>
                        <td className="text-nowrap">
                            {appointment.trainer_name}
                            {appointment.substitute_for && <div className="small text-secondary">Dạy thay cho {appointment.substitute_for}</div>}
                        </td>
                        <td>
                            <StatusBadge status={appointment.status} />
                            {appointment.refunded && <div className="small text-secondary">Đã hoàn lại buổi</div>}
                            {appointment.cancel_reason && <div className="small text-secondary">{appointment.cancel_reason}</div>}
                            {appointment.needs_makeup && <div className="small text-secondary">Đang chờ xếp buổi bù</div>}
                        </td>
                        {children && <td className="text-end">{children(appointment)}</td>}
                    </tr>
                )}
            />
            <Pager meta={list.data.meta} noun="lịch hẹn" onPage={list.goTo} />
        </>
    );
}
