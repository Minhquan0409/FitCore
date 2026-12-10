// getRandomValues dùng được cả khi truy cập qua HTTP trong mạng nội bộ, khác với randomUUID.
export const requestKey = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');

/** Ngày hôm nay theo giờ máy người dùng, dạng "2026-12-09" cho ô nhập ngày. */
export const todayIso = () => new Date().toLocaleDateString('en-CA');
