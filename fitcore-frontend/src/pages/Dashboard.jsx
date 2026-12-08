import { Col, Row } from 'react-bootstrap';
import { Link } from 'react-router';
import { useAuth } from '../auth/AuthContext';
import Card from '../components/Card';
import StatusBadge from '../components/StatusBadge';
import AdminOverview from './admin/AdminOverview';

/** Trang đích sau đăng nhập. Số liệu của Trainer và Member được bổ sung ở Bước 7 và 8. */
export default function Dashboard() {
    const { user } = useAuth();

    return (
        <>
            <Card>
                <h2 className="h4">Xin chào, {user.name}</h2>
                <p className="mb-0">Vai trò: <StatusBadge status={user.role} /></p>
            </Card>
            {user.role.value === 'admin' ? <AdminOverview /> : (
                <Row>
                    <Col md={6}>
                        <Card title="Hồ sơ cá nhân">
                            <p>Cập nhật họ tên, số điện thoại và mật khẩu.</p>
                            <Link to="/profile" className="btn btn-primary">Mở hồ sơ</Link>
                        </Card>
                    </Col>
                </Row>
            )}
        </>
    );
}
