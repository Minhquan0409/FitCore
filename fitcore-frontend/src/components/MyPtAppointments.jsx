import usePagedList from '../hooks/usePagedList';
import { formatSessionTime } from '../lib/format';
import Card from './Card';
import DataTable from './DataTable';
import Pager from './Pager';
import { ErrorState, LoadingState } from './States';
import StatusBadge from './StatusBadge';
import TodayBadge from './TodayBadge';

/** Lịch hẹn PT của chính hội viên, chỉ xem. */
export default function MyPtAppointments() {
    const list = usePagedList('/api/my/pt-appointments', {});

    return (
        <Card title="Lịch hẹn PT của tôi">
            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    <DataTable
                        headers={['Thời gian', 'Huấn luyện viên', 'Trạng thái']}
                        rows={list.data.data}
                        emptyMessage="Bạn chưa có lịch hẹn PT nào."
                        renderRow={(appointment) => (
                            <tr key={appointment.id}>
                                <td className="text-nowrap">{formatSessionTime(appointment.starts_at, appointment.ends_at)}<TodayBadge at={appointment.starts_at} /></td>
                                <td className="text-nowrap">{appointment.trainer_name}</td>
                                <td>
                                    <StatusBadge status={appointment.status} />
                                    {appointment.refunded && <div className="small text-secondary">Đã hoàn lại buổi</div>}
                                    {appointment.cancel_reason && <div className="small text-secondary">{appointment.cancel_reason}</div>}
                                </td>
                            </tr>
                        )}
                    />
                    <Pager meta={list.data.meta} noun="lịch hẹn" onPage={list.goTo} />
                </>
            )}
        </Card>
    );
}
