import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import Pager from '../../components/Pager';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import usePagedList from '../../hooks/usePagedList';
import { formatDateTime, formatDuration } from '../../lib/format';

export default function MyAttendance() {
    const list = usePagedList('/api/my/attendances', {});

    return (
        <Card title="Lịch sử điểm danh của tôi">
            <p className="small text-secondary">Check-in và check-out được thực hiện tại quầy. Nếu thấy sai giờ, hãy báo cho quầy.</p>
            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    <DataTable
                        headers={['Giờ vào', 'Giờ ra', 'Thời lượng', 'Trạng thái']}
                        rows={list.data.data}
                        emptyMessage="Bạn chưa điểm danh lần nào."
                        renderRow={(attendance) => (
                            <tr key={attendance.id}>
                                <td className="text-nowrap">{formatDateTime(attendance.checked_in_at)}</td>
                                <td className="text-nowrap">{formatDateTime(attendance.checked_out_at)}</td>
                                <td className="text-nowrap">{formatDuration(attendance.duration_minutes)}</td>
                                <td><StatusBadge status={attendance.state} /></td>
                            </tr>
                        )}
                    />
                    <Pager meta={list.data.meta} noun="lượt" onPage={list.goTo} />
                </>
            )}
        </Card>
    );
}
