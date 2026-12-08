import { fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it } from 'vitest';
import { parseError } from '../api/client';
import App from '../App';
import { fakeServer, meta, restoreServer } from './fakeServer';

const guest = [401, {}];

const renderAt = (path) => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

afterEach(restoreServer);

describe('Điều hướng', () => {
    it('đưa khách từ trang chủ về trang đăng nhập có thương hiệu', async () => {
        fakeServer({ 'get /api/auth/me': guest });
        renderAt('/');

        expect(await screen.findByRole('heading', { name: 'Đăng nhập' })).toBeInTheDocument();
        expect(screen.getByText('Train smarter. Live stronger.')).toBeInTheDocument();
    });

    it('hiện trang 404 cho đường dẫn lạ', () => {
        fakeServer({ 'get /api/auth/me': guest });
        renderAt('/khong-ton-tai');

        expect(screen.getByText('404')).toBeInTheDocument();
    });
});

describe('Thư viện giao diện', () => {
    it('hiện dữ liệu lấy từ API', async () => {
        fakeServer({ 'get /api/auth/me': guest, 'get /api/meta': [200, meta] });
        renderAt('/ui');

        expect(screen.getByText('Đang tải dữ liệu…')).toBeInTheDocument();
        expect(await screen.findByText('Chờ thanh toán')).toBeInTheDocument();
        expect(screen.getByRole('option', { name: 'Tiền mặt' })).toBeInTheDocument();
    });

    it('cho thử lại khi không tải được', async () => {
        let attempts = 0;
        fakeServer({
            'get /api/auth/me': guest,
            'get /api/meta': () => (attempts++ === 0 ? [500, {}] : [200, meta]),
        });
        renderAt('/ui');

        fireEvent.click(await screen.findByRole('button', { name: 'Thử lại' }));

        expect(await screen.findByText('Chờ thanh toán')).toBeInTheDocument();
    });

    it('hiện lỗi validation do máy chủ trả về', async () => {
        fakeServer({
            'get /api/auth/me': guest,
            'get /api/meta': [200, meta],
            'post /api/ui/validate': [422, { errors: { name: ['Vui lòng nhập họ tên.'] } }],
        });
        renderAt('/ui');

        fireEvent.click(screen.getByRole('button', { name: 'Kiểm tra dữ liệu' }));

        expect(await screen.findByText('Vui lòng nhập họ tên.')).toBeInTheDocument();
    });
});

describe('parseError', () => {
    it.each([
        [403, 'Bạn không có quyền thực hiện thao tác này.'],
        [419, 'Phiên làm việc đã hết hạn, vui lòng tải lại trang.'],
        [500, 'Không kết nối được máy chủ, vui lòng thử lại.'],
    ])('diễn giải mã %i', (status, message) => {
        expect(parseError({ response: { status } }).message).toBe(message);
    });
});
