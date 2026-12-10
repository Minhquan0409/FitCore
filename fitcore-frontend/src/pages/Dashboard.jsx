import { useAuth } from '../auth/AuthContext';
import Card from '../components/Card';
import StatusBadge from '../components/StatusBadge';
import AdminOverview from './admin/AdminOverview';
import MemberOverview from './member/MemberOverview';
import TrainerOverview from './trainer/TrainerOverview';

/** Trang đích sau đăng nhập; số liệu theo vai trò, lấy từ database. */
export default function Dashboard() {
    const { user } = useAuth();

    return (
        <>
            <Card>
                <h2 className="h4">Xin chào, {user.name}</h2>
                <p className="mb-0">Vai trò: <StatusBadge status={user.role} /></p>
            </Card>
            {user.role.value === 'admin' && <AdminOverview />}
            {user.role.value === 'trainer' && <TrainerOverview />}
            {user.role.value === 'member' && <MemberOverview />}
        </>
    );
}
