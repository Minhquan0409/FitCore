import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import axios from 'axios';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import App from '../App';
import { account, fakeServer, memberRole, meta, restoreServer } from './fakeServer';

const renderAt = (path) => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

const signedIn = (user = account()) => ({ 'get /api/auth/me': [200, { data: user }] });

const listOf = (...users) => [200, { data: users, meta: { current_page: 1, last_page: 1, total: users.length } }];

afterEach(() => {
    restoreServer();
    vi.restoreAllMocks();
});

describe('Đăng nhập', () => {
    const fill = async (user) => {
        await user.type(await screen.findByLabelText('Email'), 'thu@fitcore.test');
        await user.type(screen.getByLabelText('Mật khẩu'), 'password');
        await user.click(screen.getByRole('button', { name: 'Đăng nhập' }));
    };

    it('vào trang được yêu cầu sau khi đăng nhập', async () => {
        const calls = fakeServer({
            'get /api/auth/me': [401, {}],
            'post /api/auth/login': [200, { data: account() }],
        });
        const user = userEvent.setup();
        renderAt('/profile');

        await fill(user);

        expect(await screen.findByRole('heading', { name: 'Hồ sơ cá nhân' })).toBeInTheDocument();
        expect(calls.find((call) => call.key === 'post /api/auth/login').body)
            .toEqual({ email: 'thu@fitcore.test', password: 'password' });
    });

    it('hiện lỗi do máy chủ trả về', async () => {
        fakeServer({
            'get /api/auth/me': [401, {}],
            'post /api/auth/login': [422, { errors: { email: ['Email hoặc mật khẩu không đúng.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/login');

        await fill(user);

        expect(await screen.findByText('Email hoặc mật khẩu không đúng.')).toBeInTheDocument();
    });

    it('đăng xuất rồi quay về trang đăng nhập', async () => {
        fakeServer({ ...signedIn(), 'post /api/auth/logout': [200, {}] });
        const user = userEvent.setup();
        renderAt('/');

        await user.click(await screen.findByRole('button', { name: /Menu tài khoản/ }));
        await user.click(screen.getByRole('button', { name: 'Đăng xuất' }));

        expect(await screen.findByRole('heading', { name: 'Đăng nhập' })).toBeInTheDocument();
    });

    it('về trang đăng nhập khi API trả 401 giữa chừng', async () => {
        fakeServer({ ...signedIn(), 'put /api/profile': [401, {}] });
        const user = userEvent.setup();
        renderAt('/profile');

        await user.click(await screen.findByRole('button', { name: 'Lưu thông tin' }));

        expect(await screen.findByText(/Phiên đăng nhập đã kết thúc/)).toBeInTheDocument();
    });

    it('lấy lại token CSRF và gửi lại một lần khi gặp 419', async () => {
        const csrf = vi.spyOn(axios, 'get').mockResolvedValue({});
        let attempts = 0;
        fakeServer({
            'get /api/auth/me': [401, {}],
            'post /api/auth/login': () => (attempts++ === 0 ? [419, {}] : [200, { data: account() }]),
        });
        const user = userEvent.setup();
        renderAt('/login');

        await fill(user);

        expect(await screen.findByText('Xin chào, Người Thử')).toBeInTheDocument();
        expect(attempts).toBe(2);
        expect(csrf).toHaveBeenCalledWith('/sanctum/csrf-cookie', { withCredentials: true });
    });
});

describe('Đăng ký tài khoản', () => {
    const fill = async (user) => {
        await user.type(await screen.findByLabelText('Họ tên'), 'Người Mới');
        await user.type(screen.getByLabelText('Email'), 'moi@fitcore.test');
        await user.type(screen.getByLabelText('Mật khẩu'), 'MatKhau123');
        await user.type(screen.getByLabelText('Nhập lại mật khẩu'), 'MatKhau123');
        await user.click(screen.getByRole('button', { name: 'Đăng ký' }));
    };

    it('mở từ trang đăng nhập, đăng ký xong thì vào trang tổng quan', async () => {
        const calls = fakeServer({
            'get /api/auth/me': [401, {}],
            'post /api/auth/register': [201, { data: account({ name: 'Người Mới', role: memberRole }) }],
        });
        const user = userEvent.setup();
        renderAt('/login');

        await user.click(await screen.findByRole('link', { name: 'Đăng ký' }));
        await fill(user);

        expect(await screen.findByText('Xin chào, Người Mới')).toBeInTheDocument();
        expect(calls.find((call) => call.key === 'post /api/auth/register').body).toEqual({
            name: 'Người Mới',
            email: 'moi@fitcore.test',
            phone: '',
            password: 'MatKhau123',
            password_confirmation: 'MatKhau123',
        });
    });

    it('hiện lỗi của máy chủ tại trường tương ứng', async () => {
        fakeServer({
            'get /api/auth/me': [401, {}],
            'post /api/auth/register': [422, { errors: { email: ['Email đã được sử dụng.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/register');

        await fill(user);

        expect(await screen.findByText('Email đã được sử dụng.')).toBeInTheDocument();
        expect(screen.getByLabelText('Email')).toHaveClass('is-invalid');
    });

    it('báo rõ khi bị giới hạn tần suất', async () => {
        fakeServer({ 'get /api/auth/me': [401, {}], 'post /api/auth/register': [429, {}] });
        const user = userEvent.setup();
        renderAt('/register');

        await fill(user);

        expect(await screen.findByText('Bạn thao tác quá nhanh, vui lòng thử lại sau.')).toBeInTheDocument();
    });
});

describe('Phân quyền trên giao diện', () => {
    it('chặn hội viên vào trang tài khoản và ẩn menu', async () => {
        const calls = fakeServer(signedIn(account({ role: memberRole })));
        renderAt('/admin/accounts');

        expect(await screen.findByText('Bạn không có quyền truy cập trang này.')).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: 'Tài khoản' })).not.toBeInTheDocument();
        expect(calls.some((call) => call.key === 'get /api/admin/users')).toBe(false);
    });

    it('cho thử lại khi không kiểm tra được đăng nhập', async () => {
        fakeServer({ 'get /api/auth/me': [500, {}] });
        renderAt('/');

        expect(await screen.findByRole('button', { name: 'Thử lại' })).toBeInTheDocument();
    });
});

describe('Quản lý tài khoản', () => {
    const other = account({ id: 2, name: 'Hội Viên A', email: 'a@fitcore.test', role: memberRole });
    const handlers = {
        ...signedIn(),
        'get /api/meta': [200, meta],
        'get /api/admin/users': listOf(account(), other),
    };

    it('không cho tự khóa chính mình', async () => {
        fakeServer(handlers);
        renderAt('/admin/accounts');

        expect(await screen.findByRole('button', { name: 'Khóa a@fitcore.test' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Khóa thu@fitcore.test' })).not.toBeInTheDocument();
    });

    it('khóa tài khoản sau khi xác nhận và hiện lý do nếu bị từ chối', async () => {
        const calls = fakeServer({
            ...handlers,
            'patch /api/admin/users/2/status': [422, { errors: { status: ['Huấn luyện viên còn hội viên.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/admin/accounts');

        await user.click(await screen.findByRole('button', { name: 'Khóa a@fitcore.test' }));
        expect(calls.some((call) => call.key.startsWith('patch'))).toBe(false);
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Xác nhận' }));

        expect(await screen.findByText('Huấn luyện viên còn hội viên.')).toBeInTheDocument();
        expect(calls.find((call) => call.key.startsWith('patch')).body).toEqual({ status: 'inactive' });
    });

    it('sửa tài khoản mà không gửi mật khẩu để trống', async () => {
        const calls = fakeServer({ ...handlers, 'put /api/admin/users/2': [200, { data: other }] });
        const user = userEvent.setup();
        renderAt('/admin/accounts');

        await user.click(await screen.findByRole('button', { name: 'Sửa a@fitcore.test' }));
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Lưu' }));

        await waitFor(() => expect(screen.getByText('Đã cập nhật a@fitcore.test.')).toBeInTheDocument());
        expect(calls.find((call) => call.key.startsWith('put')).body)
            .toEqual({ name: 'Hội Viên A', email: 'a@fitcore.test', phone: '' });
    });
});

describe('Đặt lại mật khẩu', () => {
    it('gửi token và email lấy từ liên kết', async () => {
        const calls = fakeServer({
            'get /api/auth/me': [401, {}],
            'post /api/auth/reset-password': [200, { message: 'Đã đặt lại mật khẩu.' }],
        });
        const user = userEvent.setup();
        renderAt('/reset-password?token=abc&email=thu%40fitcore.test');

        await user.type(screen.getByLabelText('Mật khẩu mới'), 'MatKhauMoi1');
        await user.type(screen.getByLabelText('Nhập lại mật khẩu mới'), 'MatKhauMoi1');
        await user.click(screen.getByRole('button', { name: 'Đặt lại mật khẩu' }));

        expect(await screen.findByText('Đã đặt lại mật khẩu.')).toBeInTheDocument();
        expect(calls.find((call) => call.key.startsWith('post')).body).toMatchObject({ token: 'abc', email: 'thu@fitcore.test' });
    });

    it('báo khi liên kết thiếu thông tin', () => {
        fakeServer({ 'get /api/auth/me': [401, {}] });
        renderAt('/reset-password');

        expect(screen.getByText('Liên kết đặt lại mật khẩu không đầy đủ.')).toBeInTheDocument();
    });
});
