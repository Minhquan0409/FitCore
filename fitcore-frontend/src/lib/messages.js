// Nút Tin nhắn ở thanh trên, danh sách hội thoại và khung chat độc lập nhau; sự kiện này giúp cập nhật số chưa đọc.
const CHANGED = 'fitcore:messages-changed';

export const announceMessagesChanged = () => window.dispatchEvent(new Event(CHANGED));

export const onMessagesChanged = (handler) => {
    window.addEventListener(CHANGED, handler);

    return () => window.removeEventListener(CHANGED, handler);
};

/** Mã nhận diện một tin đang gửi. Không dùng crypto.randomUUID vì hàm đó không có khi chạy HTTP trong mạng nội bộ. */
export const newClientId = () => `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
