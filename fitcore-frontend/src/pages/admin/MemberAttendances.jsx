import Card from '../../components/Card';
import Pager from '../../components/Pager';
import { ErrorState, LoadingState } from '../../components/States';
import usePagedList from '../../hooks/usePagedList';
import AttendanceTable from './AttendanceTable';

/** Lịch sử điểm danh trên trang chi tiết hội viên. */
export default function MemberAttendances({ memberId, onFlash }) {
    const list = usePagedList('/api/admin/attendances', { member: memberId });

    const done = async (result) => {
        onFlash(result);
        await list.reload();
    };

    return (
        <Card title="Lịch sử điểm danh">
            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    <AttendanceTable rows={list.data.data} emptyMessage="Hội viên chưa điểm danh lần nào." onDone={done} />
                    <Pager meta={list.data.meta} noun="lượt" onPage={list.goTo} />
                </>
            )}
        </Card>
    );
}
