import { Tab, Tabs } from 'react-bootstrap';
import { Link, useParams, useSearchParams } from 'react-router';
import { useAuth } from '../../auth/AuthContext';
import { nutritionKind, workoutKind } from '../../components/care/carePlanKinds';
import PlanList from '../../components/care/PlanList';
import ProgressPanel from '../../components/care/ProgressPanel';
import Card from '../../components/Card';
import PtSessions from '../../components/PtSessions';
import { ErrorState, LoadingState } from '../../components/States';
import useFetch from '../../hooks/useFetch';

const TABS = ['workout', 'nutrition', 'progress', 'pt'];

/**
 * Kế hoạch tập luyện, dinh dưỡng, tiến độ và buổi PT của một hội viên. Dùng chung cho Admin và huấn
 * luyện viên; máy chủ chỉ trả dữ liệu khi huấn luyện viên đang phụ trách hội viên đó.
 */
export default function MemberCare() {
    const { id } = useParams();
    const { user } = useAuth();
    const [params, setParams] = useSearchParams();
    const role = user.role.value;
    const record = useFetch(`/api/staff/members/${encodeURIComponent(id)}`);
    const tab = TABS.includes(params.get('tab')) ? params.get('tab') : 'workout';

    const back = role === 'admin'
        ? <Link to={`/admin/members/${id}`}><i className="bi bi-arrow-left" aria-hidden="true" /> Hồ sơ hội viên</Link>
        : <Link to="/trainer/members"><i className="bi bi-arrow-left" aria-hidden="true" /> Hội viên được phân công</Link>;

    if (record.error) {
        return <><p>{back}</p><ErrorState message={record.error} onRetry={record.reload} /></>;
    }

    if (!record.data) {
        return <LoadingState />;
    }

    const member = record.data.data;
    const ptUrl = `/api/${role}/members/${member.id}/pt-sessions`;

    return (
        <>
            <p>{back}</p>
            <Card title={`${member.name} (${member.member_code})`}>
                <p className="mb-0 small text-secondary">
                    Huấn luyện viên phụ trách: {member.trainer_name ?? 'chưa phân công'}
                    {!member.active && <span className="text-danger"> · Hội viên đã ngừng hoạt động, chỉ xem được.</span>}
                </p>
            </Card>

            <Tabs activeKey={tab} onSelect={(key) => setParams({ tab: key }, { replace: true })} mountOnEnter unmountOnExit className="mb-3">
                <Tab eventKey="workout" title="Tập luyện"><PlanList key={`w-${member.id}`} kind={workoutKind} memberId={member.id} canCreate={member.active} /></Tab>
                <Tab eventKey="nutrition" title="Dinh dưỡng"><PlanList key={`n-${member.id}`} kind={nutritionKind} memberId={member.id} canCreate={member.active} /></Tab>
                <Tab eventKey="progress" title="Tiến độ"><ProgressPanel key={`p-${member.id}`} memberId={member.id} canRecord={member.active} canManage /></Tab>
                <Tab eventKey="pt" title="Buổi PT"><PtSessions key={`pt-${member.id}`} url={ptUrl} recordUrl={ptUrl} /></Tab>
            </Tabs>
        </>
    );
}
