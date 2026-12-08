import { Link } from 'react-router';

export default function NotFound() {
    return (
        <main className="fc-guest d-flex align-items-center justify-content-center p-3">
            <div className="text-center text-white">
                <h1 className="display-4">404</h1>
                <p>Trang bạn tìm không tồn tại.</p>
                <Link to="/" className="btn btn-primary">Về trang chủ</Link>
            </div>
        </main>
    );
}
