import { Navigate, Outlet, useLocation } from 'react-router';
import { ErrorState, LoadingState } from '../components/States';
import Forbidden from '../pages/Forbidden';
import { useAuth } from './AuthContext';

// Các chốt chặn này chỉ để điều hướng; quyền thật sự do backend kiểm tra.

export function RequireAuth() {
    const { status, user, error, loggedOut, refresh } = useAuth();
    const location = useLocation();

    if (status === 'loading') {
        return <LoadingState message="Đang kiểm tra đăng nhập…" />;
    }

    if (status === 'error') {
        return <div className="container py-4"><ErrorState message={error} onRetry={refresh} /></div>;
    }

    if (!user) {
        // Đăng xuất chủ động thì không nhớ trang cũ cho người đăng nhập sau.
        return <Navigate to="/login" replace state={loggedOut ? null : { from: location.pathname + location.search }} />;
    }

    return <Outlet />;
}

export function GuestOnly() {
    const { status, user } = useAuth();
    const location = useLocation();

    if (status === 'loading') {
        return <LoadingState message="Đang kiểm tra đăng nhập…" />;
    }

    return user ? <Navigate to={location.state?.from ?? '/'} replace /> : <Outlet />;
}

export function RequireRole({ roles }) {
    const { user } = useAuth();

    return roles.includes(user.role.value) ? <Outlet /> : <Forbidden />;
}
