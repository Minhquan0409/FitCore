import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it } from 'vitest';
import App from '../App';
import { account, fakeServer, memberRole, restoreServer } from './fakeServer';

const guest = [401, {}];

const renderAt = (path) => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

const home = {
    stats: { trainers: 1, gym_classes: 1, plans: 1 },
    plans: [{ id: 3, name: 'Gym 1 tháng', category: { value: 'gym', label: 'Gym', color: 'dark' }, duration_days: 30, pt_sessions: null, price: '500000.00', benefits: null }],
    gym_classes: [{ id: 1, name: 'Yoga', description: null }],
    trainers: [{ id: 9, name: 'Trần Văn Khỏe', specialization: 'Strength', experience_years: 5, bio: null }],
    sessions: [
        { id: 5, gym_class: 'Yoga', trainer: 'Trần Văn Khỏe', starts_at: '2026-12-12T09:00:00+07:00', ends_at: '2026-12-12T10:00:00+07:00', room: 'Phòng 1', seats_left: 4 },
        { id: 6, gym_class: 'Zumba', trainer: 'Trần Văn Khỏe', starts_at: '2026-12-13T09:00:00+07:00', ends_at: '2026-12-13T10:00:00+07:00', room: null, seats_left: 0 },
    ],
};

afterEach(restoreServer);

describe('Trang chủ', () => {
    it('khách thấy gói tập, lịch lớp và huấn luyện viên lấy từ máy chủ', async () => {
        fakeServer({ 'get /api/auth/me': guest, 'get /api/home': [200, home] });
        renderAt('/');

        expect(await screen.findByRole('heading', { name: 'Gym 1 tháng' })).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Trần Văn Khỏe' })).toBeInTheDocument();
        expect(screen.getByText('Còn 4 chỗ')).toBeInTheDocument();
        // Buổi đã đủ chỗ thì không có nút đặt.
        expect(screen.getAllByRole('link', { name: /^Đặt chỗ / })).toHaveLength(1);
        expect(screen.getByRole('link', { name: 'Chọn Gym 1 tháng' })).toHaveAttribute('href', '/register');
        expect(document.documentElement).toHaveAttribute('data-bs-theme', 'dark');
    });

    it('mọi mục trên menu đều trỏ tới một khối có thật', async () => {
        fakeServer({ 'get /api/auth/me': guest, 'get /api/home': [200, home] });
        const { container } = renderAt('/');

        const menu = await screen.findByRole('navigation', { name: 'Menu trang chủ' });
        within(menu).getAllByRole('link').forEach((link) => {
            expect(container.querySelector(link.getAttribute('href'))).not.toBeNull();
        });
    });

    it('báo lỗi và cho tải lại khi không lấy được dữ liệu', async () => {
        let attempts = 0;
        fakeServer({ 'get /api/auth/me': guest, 'get /api/home': () => (attempts++ === 0 ? [500, {}] : [200, home]) });
        const user = userEvent.setup();
        renderAt('/');

        await user.click((await screen.findAllByRole('button', { name: 'Thử lại' }))[0]);

        expect(await screen.findByRole('heading', { name: 'Gym 1 tháng' })).toBeInTheDocument();
    });

    it('bấm đặt chỗ rồi đăng nhập thì tới thẳng trang Lớp học', async () => {
        const calls = fakeServer({
            'get /api/auth/me': guest,
            'get /api/home': [200, home],
            'post /api/auth/login': [200, { data: account({ role: memberRole }) }],
        });
        const user = userEvent.setup();
        renderAt('/');

        await user.click(await screen.findByRole('link', { name: /^Đặt chỗ Yoga/ }));
        await user.type(await screen.findByLabelText('Email'), 'thu@fitcore.test');
        await user.type(screen.getByLabelText('Mật khẩu'), 'password');
        await user.click(screen.getByRole('button', { name: 'Đăng nhập' }));

        expect(await screen.findByRole('heading', { level: 1, name: 'Lớp học' })).toBeInTheDocument();
        expect(calls.some((call) => call.key === 'post /api/auth/login')).toBe(true);
    });

    it('hội viên đã đăng nhập thấy Dashboard với menu ngang, không thấy trang giới thiệu', async () => {
        const calls = fakeServer({ 'get /api/auth/me': [200, { data: account({ role: memberRole }) }] });
        renderAt('/');

        expect(await screen.findByRole('heading', { level: 1, name: 'Tổng quan' })).toBeInTheDocument();
        const menu = screen.getByRole('navigation', { name: 'Menu chính' });
        expect(within(menu).getByRole('link', { name: 'Gói tập của tôi' })).toHaveAttribute('href', '/my/membership');
        expect(screen.getByRole('link', { name: 'Đặt lớp học' })).toHaveAttribute('href', '/my/classes');
        expect(calls.some((call) => call.key === 'get /api/home')).toBe(false);
    });
});
