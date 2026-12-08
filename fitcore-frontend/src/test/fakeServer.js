import { AxiosError } from 'axios';
import { http } from '../api/client';

const originalAdapter = http.defaults.adapter;

/**
 * Thay tầng mạng của HTTP client nên các interceptor (401, 419) vẫn chạy thật.
 * handlers: { 'get /api/...': [status, data] | (config) => [status, data] }
 */
export function fakeServer(handlers) {
    const calls = [];
    document.cookie = 'XSRF-TOKEN=test';

    http.defaults.adapter = async (config) => {
        const key = `${config.method} ${config.url}`;
        const body = config.data ? JSON.parse(config.data) : undefined;
        calls.push({ key, body, params: config.params });

        const handler = handlers[key] ?? [404, {}];
        const [status, data] = typeof handler === 'function' ? handler(config) : handler;
        const response = { status, data, headers: {}, config };

        if (status >= 400) {
            throw new AxiosError('Request failed', 'ERR_BAD_REQUEST', config, null, response);
        }

        return response;
    };

    return calls;
}

export const restoreServer = () => {
    http.defaults.adapter = originalAdapter;
};

const option = (value, label, color = 'secondary') => ({ value, label, color });

export const meta = {
    roles: [option('admin', 'Quản trị viên'), option('member', 'Hội viên')],
    account_statuses: [option('active', 'Đang hoạt động'), option('inactive', 'Ngừng hoạt động')],
    payment_methods: [option('cash', 'Tiền mặt')],
    payment_statuses: [option('pending', 'Chờ thanh toán', 'warning')],
};

export const account = (overrides = {}) => ({
    id: 1,
    name: 'Người Thử',
    email: 'thu@fitcore.test',
    phone: null,
    role: option('admin', 'Quản trị viên'),
    status: option('active', 'Đang hoạt động'),
    ...overrides,
});

export const memberRole = option('member', 'Hội viên');
