import { useEffect } from 'react';
import { useAuth } from '../auth/AuthContext';
import MemberLayout from './MemberLayout';
import StaffLayout from './StaffLayout';

/** Chọn khung theo vai trò; chỉ là trình bày, quyền do backend kiểm tra. */
export default function AppLayout({ title }) {
    const { user } = useAuth();

    useEffect(() => {
        document.title = `${title} · FitCore`;
    }, [title]);

    return user?.role.value === 'member' ? <MemberLayout title={title} /> : <StaffLayout title={title} />;
}
