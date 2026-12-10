// Chuông ở thanh trên và trang Thông báo là hai component độc lập; sự kiện này giúp chuông cập nhật số chưa đọc.
const CHANGED = 'fitcore:notifications-changed';

export const announceNotificationsChanged = () => window.dispatchEvent(new Event(CHANGED));

export const onNotificationsChanged = (handler) => {
    window.addEventListener(CHANGED, handler);

    return () => window.removeEventListener(CHANGED, handler);
};
