import { Link } from 'react-router';
import Card from '../components/Card';

export default function Forbidden() {
    return (
        <Card>
            <div className="text-center py-4">
                <h2 className="display-5">403</h2>
                <p>Bạn không có quyền truy cập trang này.</p>
                <Link to="/" className="btn btn-primary">Về trang tổng quan</Link>
            </div>
        </Card>
    );
}
