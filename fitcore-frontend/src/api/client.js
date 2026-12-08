import axios from 'axios';

// Xác thực Sanctum dạng SPA: cookie phiên HttpOnly + token CSRF. Không lưu token trong localStorage.
export const http = axios.create({
    withCredentials: true,
    withXSRFToken: true,
    headers: { Accept: 'application/json' },
    timeout: 15000,
});

const SAFE_METHODS = ['get', 'head', 'options'];

const refreshCsrfCookie = () => axios.get('/sanctum/csrf-cookie', { withCredentials: true });

http.interceptors.request.use(async (config) => {
    if (!SAFE_METHODS.includes(config.method) && !document.cookie.includes('XSRF-TOKEN=')) {
        await refreshCsrfCookie();
    }

    return config;
});

// Token CSRF cũ (phiên đã bị thu hồi): lấy token mới và gửi lại đúng một lần.
http.interceptors.response.use(undefined, async (error) => {
    const { config, response } = error;

    if (response?.status === 419 && config && !config.csrfRetried) {
        config.csrfRetried = true;
        await refreshCsrfCookie();

        return http(config);
    }

    return Promise.reject(error);
});

/** Chuyển lỗi HTTP thành dạng giao diện dùng được. */
export function parseError(error) {
    const status = error.response?.status;

    if (status === 422) {
        const fields = Object.fromEntries(
            Object.entries(error.response.data.errors ?? {}).map(([field, messages]) => [field, messages[0]]),
        );

        return { message: `Vui lòng kiểm tra lại ${Object.keys(fields).length} lỗi trong biểu mẫu.`, fields };
    }

    const messages = {
        401: 'Bạn cần đăng nhập để tiếp tục.',
        403: 'Bạn không có quyền thực hiện thao tác này.',
        404: 'Không tìm thấy dữ liệu.',
        419: 'Phiên làm việc đã hết hạn, vui lòng tải lại trang.',
        429: 'Bạn thao tác quá nhanh, vui lòng thử lại sau.',
    };

    return {
        message: messages[status] ?? 'Không kết nối được máy chủ, vui lòng thử lại.',
        fields: {},
    };
}
