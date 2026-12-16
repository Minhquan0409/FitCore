import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import App from '../App';
import { account, fakeServer, memberRole, meta, restoreServer } from './fakeServer';

// jsdom không có canvas nên thay Chart.js bằng bản giả.
vi.mock('chart.js', () => {
    class Chart {
        static register() {}

        destroy() {}
    }

    return { Chart, BarController: {}, BarElement: {}, CategoryScale: {}, LinearScale: {}, Tooltip: {} };
});

const renderAt = (path) => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

const listOf = (...records) => [200, { data: records, meta: { current_page: 1, last_page: 1, total: records.length } }];

const active = { value: 'active', label: 'Đang hoạt động', color: 'success' };

const trainerOptions = [200, { data: [
    { id: 3, name: 'HLV Một', trainer_code: 'PT000003' },
    { id: 4, name: 'HLV Hai', trainer_code: 'PT000004' },
] }];

const member = (overrides = {}) => ({
    id: 7,
    user_id: 70,
    member_code: 'HV000007',
    name: 'Hội Viên Bảy',
    email: 'bay@fitcore.test',
    phone: null,
    status: active,
    gender: null,
    date_of_birth: '2000-01-31',
    address: null,
    emergency_contact: null,
    joined_at: '2026-12-01',
    trainer: null,
    assignments: [],
    ...overrides,
});

const plan = { id: 5, name: 'Gói 1 tháng', code: null, category: { value: 'gym', label: 'Gym', color: 'dark' }, pt_sessions: null, gym_class: null, duration_days: 30, price: '500000.00', benefits: null, description: null, status: active };

const base = {
    'get /api/auth/me': [200, { data: account() }],
    'get /api/meta': [200, { ...meta, genders: [{ value: 'female', label: 'Nữ', color: 'secondary' }], catalog_statuses: [] }],
    'get /api/admin/trainers/options': trainerOptions,
};

afterEach(restoreServer);

describe('Dashboard quản trị', () => {
    it('hiện số liệu và bảng số do máy chủ trả về', async () => {
        fakeServer({
            ...base,
            'get /api/admin/dashboard': [200, { data: {
                members: { total: 12, active: 9, inactive: 3, new_this_month: 4, without_trainer: 2 },
                trainers: { total: 3, active: 2 },
                plans: { total: 5, active: 4 },
                member_growth: [{ month: '2026-11', count: 6 }, { month: '2026-12', count: 4 }],
                trainer_load: [{ id: 3, name: 'HLV Một', trainer_code: 'PT000003', members: 7 }],
                revenue: { this_month: '1500000.00', last_month: '900000.00', series: [{ bucket: '2026-11', amount: '900000.00' }, { bucket: '2026-12', amount: '1500000.00' }] },
                attendance: { today: 14, inside: 3 },
                subscriptions: { active: 21, expiring: { days: 7, count: 2 }, pending_payments: 1 },
                classes: { sessions_today: 4 },
            } }],
        });
        renderAt('/');

        expect(await screen.findByText('Tổng 12, ngừng 3')).toBeInTheDocument();
        expect((await screen.findAllByRole('cell', { name: '11/2026' })).length).toBe(2);
        expect(screen.getByText(/Tháng trước/)).toHaveTextContent('900.000');
        expect(screen.getByText('3 hội viên đang tập')).toBeInTheDocument();
        expect(screen.getByText('2 gói hết hạn trong 7 ngày')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Xem danh sách: Chờ thanh toán' })).toHaveAttribute('href', '/admin/payments');
        expect(screen.getByRole('link', { name: 'HLV Một' })).toHaveAttribute('href', '/admin/trainers/3');
    });

    it('cho thử lại khi không tải được số liệu', async () => {
        fakeServer({ ...base, 'get /api/admin/dashboard': [500, {}], 'get /api/class-sessions/today': [200, { data: [], date: '2026-12-16' }] });
        renderAt('/');

        expect(await screen.findByRole('button', { name: 'Thử lại' })).toBeInTheDocument();
    });
});

describe('Hội viên', () => {
    it('thêm hội viên và hiện lỗi tại đúng trường', async () => {
        let attempts = 0;
        const calls = fakeServer({
            ...base,
            'get /api/admin/members': listOf(),
            'post /api/admin/members': () => (attempts++ === 0
                ? [422, { errors: { email: ['Email đã được sử dụng.'] } }]
                : [201, { data: member() }]),
        });
        const user = userEvent.setup();
        renderAt('/admin/members');

        await user.click(await screen.findByRole('button', { name: 'Thêm hội viên' }));
        const dialog = within(screen.getByRole('dialog'));
        await user.type(dialog.getByLabelText('Họ tên'), 'Hội Viên Bảy');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));
        expect(await dialog.findByText('Email đã được sử dụng.')).toBeInTheDocument();

        await user.click(dialog.getByRole('button', { name: 'Lưu' }));
        expect(await screen.findByText('Đã thêm hội viên HV000007.')).toBeInTheDocument();
        expect(calls.find((call) => call.key === 'post /api/admin/members').body).toMatchObject({ name: 'Hội Viên Bảy', password: '' });
    });

    it('lấy bộ lọc huấn luyện viên từ URL', async () => {
        const calls = fakeServer({ ...base, 'get /api/admin/members': listOf(member()) });
        renderAt('/admin/members?trainer=none');

        expect(await screen.findByRole('cell', { name: 'HV000007' })).toBeInTheDocument();
        expect(calls.find((call) => call.key === 'get /api/admin/members').params).toEqual({ page: 1, trainer: 'none' });
    });

    it('phân công huấn luyện viên rồi kết thúc sau khi xác nhận', async () => {
        const assigned = member({
            trainer: { id: 3, name: 'HLV Một', trainer_code: 'PT000003' },
            assignments: [{ id: 1, trainer_name: 'HLV Một', trainer_code: 'PT000003', assigned_by: 'Quản trị', started_at: '2026-12-07T09:00:00+07:00', ended_at: null }],
        });
        const calls = fakeServer({
            ...base,
            'get /api/admin/members/7': [200, { data: member() }],
            'get /api/admin/members/7/subscriptions': [200, { data: [], meta: { current_page: 1, last_page: 1, total: 0 }, summary: { active: [], suspended: null, next_type: 'new' } }],
            'post /api/admin/members/7/trainer': [200, { data: assigned }],
            'delete /api/admin/members/7/trainer': [200, { data: member() }],
        });
        const user = userEvent.setup();
        renderAt('/admin/members/7');

        await user.selectOptions(await screen.findByLabelText('Chọn huấn luyện viên'), '3');
        await user.click(screen.getByRole('button', { name: 'Phân công' }));
        expect(await screen.findByText('Đã phân công HLV Một.')).toBeInTheDocument();
        expect(screen.getByText('Đang phụ trách')).toBeInTheDocument();
        // Không cho chọn lại người đang phụ trách.
        expect(within(screen.getByLabelText('Chuyển sang')).queryByRole('option', { name: /HLV Một/ })).not.toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Kết thúc phân công' }));
        expect(calls.some((call) => call.key.startsWith('delete'))).toBe(false);
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Xác nhận' }));
        expect(await screen.findByText('Đã kết thúc phân công.')).toBeInTheDocument();
    });

    it('khóa hội viên bằng mã tài khoản, không phải mã hội viên', async () => {
        const calls = fakeServer({ ...base, 'get /api/admin/members': listOf(member()), 'patch /api/admin/users/70/status': [200, {}] });
        const user = userEvent.setup();
        renderAt('/admin/members');

        await user.click(await screen.findByRole('button', { name: 'Khóa bay@fitcore.test' }));
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Xác nhận' }));

        expect(await screen.findByText('Đã khóa bay@fitcore.test.')).toBeInTheDocument();
        expect(calls.find((call) => call.key.startsWith('patch')).body).toEqual({ status: 'inactive' });
    });

    it('báo khi hội viên không tồn tại', async () => {
        fakeServer(base);
        renderAt('/admin/members/999');

        expect(await screen.findByText('Không tìm thấy dữ liệu.')).toBeInTheDocument();
    });
});

describe('Huấn luyện viên và gói tập', () => {
    it('hiện số hội viên phụ trách dẫn tới danh sách đã lọc', async () => {
        fakeServer({
            ...base,
            'get /api/admin/trainers': listOf({ id: 3, user_id: 30, trainer_code: 'PT000003', name: 'HLV Một', email: 'mot@fitcore.test', phone: null, status: active, specialization: null, experience_years: 2, bio: null, members_count: 5 }),
        });
        renderAt('/admin/trainers');

        expect(await screen.findByRole('link', { name: '5 hội viên của HLV Một' })).toHaveAttribute('href', '/admin/members?trainer=3');
    });

    it('sửa gói với giá bỏ phần ".00" và ngừng áp dụng sau khi xác nhận', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/admin/membership-plans': listOf(plan),
            'put /api/admin/membership-plans/5': [200, { data: plan }],
            'patch /api/admin/membership-plans/5/status': [200, { data: plan }],
        });
        const user = userEvent.setup();
        renderAt('/admin/plans');

        await user.click(await screen.findByRole('button', { name: 'Sửa Gói 1 tháng' }));
        expect(within(screen.getByRole('dialog')).getByLabelText('Giá (VND)')).toHaveValue(500000);
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Lưu' }));
        expect(await screen.findByText('Đã cập nhật Gói 1 tháng.')).toBeInTheDocument();
        expect(calls.find((call) => call.key.startsWith('put')).body).toMatchObject({ price: '500000', duration_days: '30' });

        await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
        await user.click(screen.getByRole('button', { name: 'Ngừng áp dụng Gói 1 tháng' }));
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Xác nhận' }));
        expect(await screen.findByText('Đã ngừng áp dụng Gói 1 tháng.')).toBeInTheDocument();
    });

    it('chặn hội viên vào các trang quản trị mới', async () => {
        for (const path of ['/admin/members', '/admin/members/7', '/admin/trainers', '/admin/plans']) {
            const calls = fakeServer({ 'get /api/auth/me': [200, { data: account({ role: memberRole }) }] });
            const view = renderAt(path);

            expect(await screen.findByText('Bạn không có quyền truy cập trang này.')).toBeInTheDocument();
            expect(calls.some((call) => call.key.includes('/api/admin'))).toBe(false);
            view.unmount();
        }
    });
});
