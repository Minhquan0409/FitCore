import { Link } from 'react-router';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import Pager from '../../components/Pager';
import { ErrorState, LoadingState } from '../../components/States';
import usePagedList from '../../hooks/usePagedList';

/** Hội viên được phân công, để lập kế hoạch, ghi tiến độ và ghi nhận buổi PT. */
export default function TrainerMembers() {
    const list = usePagedList('/api/trainer/members', {});

    return (
        <Card title="Hội viên được phân công">
            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    <DataTable
                        headers={['Mã', 'Họ tên', 'Số điện thoại', 'Buổi PT còn lại', 'Thao tác']}
                        rows={list.data.data}
                        emptyMessage="Bạn chưa được phân công hội viên nào."
                        renderRow={(member) => (
                            <tr key={member.id}>
                                <td className="text-nowrap">{member.member_code}</td>
                                <td className="text-nowrap">{member.name}</td>
                                <td className="text-nowrap">{member.phone ?? '—'}</td>
                                <td>{member.pt_remaining}</td>
                                <td className="text-end text-nowrap">
                                    <Link className="btn btn-sm btn-outline-primary" to={`/trainer/members/${member.id}`} aria-label={`Kế hoạch và tiến độ ${member.member_code}`}>Kế hoạch và tiến độ</Link>
                                    <Link className="btn btn-sm btn-outline-secondary ms-2" to={`/trainer/members/${member.id}?tab=pt`} aria-label={`Buổi PT ${member.member_code}`}>Buổi PT</Link>
                                </td>
                            </tr>
                        )}
                    />
                    <Pager meta={list.data.meta} noun="hội viên" onPage={list.goTo} />
                </>
            )}
        </Card>
    );
}
