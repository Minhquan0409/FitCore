import { render, screen, within } from '@testing-library/react';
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

    return {
        Chart, BarController: {}, BarElement: {}, CategoryScale: {}, LinearScale: {}, Tooltip: {}, LineController: {}, LineElement: {}, PointElement: {},
    };
});

const renderAt = (path) => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

const option = (value, label, color = 'secondary') => ({ value, label, color });
const range = { from: '2026-11-11', to: '2026-12-10' };

const revenue = {
    group: 'day',
    total: '800000.00',
    payments: 2,
    average: '400000.00',
    refunded: { total: '100000.00', payments: 1 },
    series: [{ bucket: '2026-12-05', amount: '800000.00' }, { bucket: '2026-12-06', amount: '0.00' }],
    by_method: [{ method: option('cash', 'Tiền mặt'), amount: '800000.00', payments: 2 }],
    by_category: [{ category: option('gym', 'Gym', 'dark'), amount: '800000.00', payments: 2 }],
    top_plans: [{ plan: 'Gym 1 tháng', amount: '800000.00', payments: 2 }],
};

const base = {
    'get /api/auth/me': [200, { data: account() }],
    'get /api/meta': [200, meta],
    'get /api/admin/reports/revenue': [200, { range, data: revenue }],
};

afterEach(restoreServer);

describe('Báo cáo', () => {
    it('hiện báo cáo doanh thu từ máy chủ, hoàn tiền được báo riêng', async () => {
        fakeServer(base);
        renderAt('/admin/reports');

        expect(await screen.findByText('2 giao dịch đã thanh toán')).toBeInTheDocument();
        expect(screen.getByTestId('report-range')).toHaveTextContent('11/11/2026 đến 10/12/2026');
        expect(screen.getByText('1 giao dịch, không tính vào doanh thu')).toBeInTheDocument();
        expect(screen.getByRole('cell', { name: 'Gym 1 tháng' })).toBeInTheDocument();
        expect(await screen.findByRole('cell', { name: '05/12' })).toBeInTheDocument();
    });

    it('gửi khoảng ngày và nhóm số liệu đã chọn lên máy chủ', async () => {
        const calls = fakeServer(base);
        const user = userEvent.setup();
        renderAt('/admin/reports');

        await screen.findByText('2 giao dịch đã thanh toán');
        await user.type(screen.getByLabelText('Từ ngày'), '2026-12-01');
        await user.type(screen.getByLabelText('Đến ngày'), '2026-12-10');
        await user.selectOptions(screen.getByLabelText('Nhóm số liệu'), 'month');
        await user.click(screen.getByRole('button', { name: 'Xem báo cáo' }));

        await vi.waitFor(() => expect(calls.at(-1).params).toEqual({ from: '2026-12-01', to: '2026-12-10', group: 'month' }));
    });

    it('hiện lỗi kiểm tra khoảng ngày của máy chủ và cho thử lại', async () => {
        fakeServer({ ...base, 'get /api/admin/reports/revenue': [422, { message: 'Khoảng ngày không hợp lệ.', errors: { to: ['Khoảng báo cáo tối đa 366 ngày.'] } }] });
        renderAt('/admin/reports');

        expect(await screen.findByText(/Khoảng báo cáo tối đa 366 ngày/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Thử lại' })).toBeInTheDocument();
    });

    it('chuyển sang báo cáo hội viên và huấn luyện viên, không dùng nhầm dữ liệu cũ', async () => {
        fakeServer({
            ...base,
            'get /api/admin/reports/members': [200, { range, data: {
                total: 5, active: 4, inactive: 1, new_in_range: 3, with_active_plan: 1, without_active_plan: 3,
                expiring_subscriptions: { days: 7, count: 1 },
                growth: [{ bucket: '2026-12', new: 1, total: 5 }],
                by_gender: [{ gender: option('unknown', 'Chưa khai báo'), count: 3 }],
                plans_by_category: [{ category: option('gym', 'Gym', 'dark'), count: 1 }],
            } }],
            'get /api/admin/reports/trainers': [200, { range, data: { trainers: [
                { id: 3, name: 'HLV Một', trainer_code: 'PT000003', active: true, members: 3, pt_sessions: 2, class_sessions: 2, class_booked: 3, fill_rate: 15 },
                { id: 4, name: 'HLV Hai', trainer_code: 'PT000004', active: false, members: 0, pt_sessions: 0, class_sessions: 0, class_booked: 0, fill_rate: null },
            ] } }],
        });
        const user = userEvent.setup();
        renderAt('/admin/reports');

        await screen.findByText('2 giao dịch đã thanh toán');
        await user.click(screen.getByRole('button', { name: 'Hội viên' }));
        expect(await screen.findByText('4 hoạt động, 1 ngừng')).toBeInTheDocument();
        expect((await screen.findAllByRole('cell', { name: '12/2026' })).length).toBeGreaterThan(0);

        await user.click(screen.getByRole('button', { name: 'Huấn luyện viên' }));
        const rows = await screen.findAllByRole('row');
        expect(within(rows[1]).getByRole('link', { name: 'HLV Một' })).toHaveAttribute('href', '/admin/trainers/3');
        expect(within(rows[1]).getByText('15%')).toBeInTheDocument();
        expect(within(rows[2]).getByText('—')).toBeInTheDocument();
        expect(screen.queryByLabelText('Nhóm số liệu')).not.toBeInTheDocument();
    });

    it('báo cáo điểm danh và lớp học hiện số liệu thật, kể cả khi không có dữ liệu', async () => {
        fakeServer({
            ...base,
            'get /api/admin/reports/attendance': [200, { range, data: {
                visits: 0, unique_members: 0, average_per_day: 0, average_minutes: null, forgotten_check_outs: 0,
                series: [{ bucket: '2026-12-10', visits: 0 }], by_hour: [{ hour: 6, visits: 0 }], top_members: [],
            } }],
            'get /api/admin/reports/classes': [200, { range, data: {
                totals: { sessions: 2, cancelled_sessions: 1, capacity: 20, booked: 3, cancelled_bookings: 1, fill_rate: 15 },
                classes: [{ id: 1, name: 'Yoga', sessions: 2, cancelled_sessions: 1, capacity: 20, booked: 3, cancelled_bookings: 1, fill_rate: 15 }],
            } }],
        });
        const user = userEvent.setup();
        renderAt('/admin/reports');

        await screen.findByText('2 giao dịch đã thanh toán');
        await user.click(screen.getByRole('button', { name: 'Điểm danh' }));
        expect(await screen.findByText('Chưa có lượt điểm danh trong khoảng này.')).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Lớp học' }));
        expect(await screen.findByText('3/20')).toBeInTheDocument();
        expect(screen.getByRole('cell', { name: 'Yoga' })).toBeInTheDocument();
    });

    it('báo cáo giữ chân hiện tỷ lệ gia hạn và lọc được hội viên có nguy cơ', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/admin/reports/retention': [200, { range, data: {
                grace_days: 30, due: 20, renewed: 14, rate: 70, pending: 3,
                series: [{ bucket: '2026-10', due: 20, renewed: 14, rate: 70 }, { bucket: '2026-11', due: 0, renewed: 0, rate: null }],
                by_category: [
                    { category: option('gym', 'Gym', 'dark'), due: 20, renewed: 14, rate: 70 },
                    { category: option('combo', 'Combo'), due: 0, renewed: 0, rate: null },
                ],
            } }],
            'get /api/admin/reports/retention/at-risk': [200, {
                data: [{
                    id: 9, member_code: 'HV000009', name: 'Trần Thị Bình', phone: '0901234567', trainer: null,
                    last_visit: null, end_date: '2026-12-12', reasons: [option('inactive', 'Lâu không đến', 'warning')],
                }],
                meta: { current_page: 1, last_page: 1, total: 1 },
                reasons: [{ value: 'expiring', label: 'Sắp hết hạn' }],
                thresholds: { inactive_days: 14, expiring_days: 7, grace_days: 30 },
            }],
        });
        const user = userEvent.setup();
        renderAt('/admin/reports');

        await screen.findByText('2 giao dịch đã thanh toán');
        await user.click(screen.getByRole('button', { name: 'Giữ chân' }));

        expect(await screen.findByText('14/20 gói đến hạn đã gia hạn')).toBeInTheDocument();
        expect(screen.getByTestId('report-range')).toHaveTextContent('Gói hết hạn từ 11/11/2026');
        expect(await screen.findByRole('link', { name: 'Trần Thị Bình' })).toHaveAttribute('href', '/admin/members/9');
        expect(screen.getByRole('cell', { name: 'Chưa từng' })).toBeInTheDocument();
        expect(screen.queryByText('Combo')).not.toBeInTheDocument();

        await user.selectOptions(screen.getByLabelText('Lọc theo lý do'), 'expiring');
        await vi.waitFor(() => expect(calls.at(-1).params).toEqual({ page: 1, reason: 'expiring' }));
    });

    it('chỉ quản trị viên được vào trang báo cáo', async () => {
        fakeServer({ ...base, 'get /api/auth/me': [200, { data: account({ role: memberRole }) }], 'get /api/my/dashboard': [404, {}] });
        renderAt('/admin/reports');

        expect(await screen.findByText(/không có quyền/i)).toBeInTheDocument();
        expect(screen.queryByText('Doanh thu')).not.toBeInTheDocument();
    });
});
