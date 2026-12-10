import { useLayoutEffect } from 'react';

/**
 * Bật giao diện tối cho Trang chủ và khu vực hội viên. Đặt trên <html> để hộp thoại
 * (render ra ngoài layout) cũng cùng tông; dùng layout effect để biểu đồ đọc đúng màu ngay lần đầu.
 */
export default function useSiteTheme() {
    useLayoutEffect(() => {
        const root = document.documentElement;
        root.setAttribute('data-bs-theme', 'dark');

        return () => root.removeAttribute('data-bs-theme');
    }, []);
}
