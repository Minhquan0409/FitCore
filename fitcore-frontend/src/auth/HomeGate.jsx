import { useState } from 'react';
import { Navigate, Outlet } from 'react-router';
import { ErrorState, LoadingState } from '../components/States';
import Home from '../pages/Home';
import { useAuth } from './AuthContext';

/** Đường dẫn "/": khách thấy Trang chủ, người đã đăng nhập thấy Dashboard của mình. */
export default function HomeGate() {
    const { status, user, error, refresh } = useAuth();
    const [signedIn, setSignedIn] = useState(false);

    if (user && !signedIn) {
        setSignedIn(true);
    }

    if (status === 'loading') {
        return <LoadingState message="Đang kiểm tra đăng nhập…" />;
    }

    if (status === 'error') {
        return <div className="container py-4"><ErrorState message={error} onRetry={refresh} /></div>;
    }

    if (user) {
        return <Outlet />;
    }

    // Vừa đăng xuất hoặc hết phiên ngay trên Dashboard thì về trang đăng nhập như các trang khác.
    return signedIn ? <Navigate to="/login" replace /> : <Home />;
}
