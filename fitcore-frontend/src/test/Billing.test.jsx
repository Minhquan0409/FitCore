import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it } from 'vitest';
import App from '../App';
import { account, fakeServer, memberRole, meta, restoreServer } from './fakeServer';

const renderAt = (path) => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

const option = (value, label, color = 'secondary') => ({ value, label, color });
const pageOf = (records, extra = {}) => [200, { data: records, meta: { current_page: 1, last_page: 1, total: records.length }, ...extra }];

const member = {
    id: 7, user_id: 70, member_code: 'HV000007', name: 'Hội Viên Bảy', email: 'bay@fitcore.test', phone: null,
    status: option('active', 'Đang hoạt động'), gender: null, date_of_birth: null, address: null,
    emergency_contact: null, joined_at: '2026-12-01', trainer: null, assignments: [],
};

const payment = (overrides = {}) => ({
    can_confirm: true,
    id: 11, code: 'GD000011', amount: '500000.00', method: option('cash', 'Tiền mặt'), status: option('pending', 'Chờ thanh toán', 'warning'),
    reference: null, note: null, created_at: '2026-12-08T09:00:00+07:00', paid_at: null, plan_name: 'Gói 1 tháng',
    member: { id: 7, name: 'Hội Viên Bảy', member_code: 'HV000007' }, ...overrides,
});

const subscription = (overrides = {}) => ({
    id: 9, plan_name: 'Gói 1 tháng', category: option('gym', 'Gym'), class_name: null, pt: null, price: '500000.00', duration_days: 30, type: option('new', 'Đăng ký mới'),
    state: option('pending', 'Chờ thanh toán', 'warning'), start_date: null, end_date: null, payments: [],
    cancellation: null, can_pay: true, can_cancel: true, ...overrides,
});

const history = (records, summary = {}) => pageOf(records, { summary: { active: [], suspended: null, next_type: 'new', ...summary } });

const base = {
    'get /api/auth/me': [200, { data: account() }],
    'get /api/meta': [200, { ...meta, genders: [], payment_methods: [option('cash', 'Tiền mặt'), option('bank_transfer', 'Chuyển khoản')], manual_payment_methods: [option('cash', 'Tiền mặt'), option('bank_transfer', 'Chuyển khoản')] }],
    'get /api/admin/trainers/options': [200, { data: [] }],
    'get /api/admin/members/7': [200, { data: member }],
};

const subscriptionsUrl = 'get /api/admin/members/7/subscriptions';

afterEach(restoreServer);

describe('Đăng ký gói và thanh toán', () => {
    it('đăng ký gói cho hội viên', async () => {
        const calls = fakeServer({
            ...base,
            [subscriptionsUrl]: history([]),
            'get /api/admin/membership-plans/options': [200, { data: [{ id: 5, name: 'Gói 1 tháng', duration_days: 30, price: '500000.00' }] }],
            'post /api/admin/members/7/subscriptions': [201, { data: subscription() }],
        });
        const user = userEvent.setup();
        renderAt('/admin/members/7');

        await user.click(await screen.findByRole('button', { name: 'Đăng ký gói' }));
        const dialog = within(screen.getByRole('dialog'));
        await dialog.findByRole('option', { name: /Gói 1 tháng/ });
        await user.selectOptions(dialog.getByLabelText('Gói tập'), '5');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã tạo đăng ký Gói 1 tháng, đang chờ thanh toán.')).toBeInTheDocument();
        expect(calls.find((call) => call.key === 'post /api/admin/members/7/subscriptions').body).toEqual({ membership_plan_id: '5' });
    });

    it('ghi nhận chuyển khoản, gửi lại cùng một khóa sau khi sửa lỗi', async () => {
        let attempts = 0;
        const calls = fakeServer({
            ...base,
            [subscriptionsUrl]: history([subscription()]),
            'post /api/admin/subscriptions/9/payments': () => (attempts++ === 0
                ? [422, { errors: { reference: ['Mã giao dịch là bắt buộc.'] } }]
                : [201, { data: payment() }]),
        });
        const user = userEvent.setup();
        renderAt('/admin/members/7');

        await user.click(await screen.findByRole('button', { name: 'Ghi nhận thanh toán' }));
        const dialog = within(screen.getByRole('dialog'));
        await user.selectOptions(dialog.getByLabelText('Phương thức'), 'bank_transfer');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));
        expect(await dialog.findByText('Mã giao dịch là bắt buộc.')).toBeInTheDocument();

        await user.type(dialog.getByLabelText('Mã giao dịch ngân hàng'), 'FT1');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));
        expect(await screen.findByText(/Đã ghi nhận GD000011/)).toBeInTheDocument();

        const bodies = calls.filter((call) => call.key.startsWith('post')).map((call) => call.body);
        expect(bodies[0].idempotency_key).toHaveLength(32);
        expect(bodies[1].idempotency_key).toBe(bodies[0].idempotency_key);
        expect(bodies[1]).not.toHaveProperty('amount');
    });

    it('chỉ xác nhận thanh toán sau khi hỏi lại', async () => {
        const calls = fakeServer({
            ...base,
            [subscriptionsUrl]: history([subscription({ payments: [payment()], can_pay: false })]),
            'post /api/admin/payments/11/confirm': [200, { data: payment() }],
        });
        const user = userEvent.setup();
        renderAt('/admin/members/7');

        await user.click(await screen.findByRole('button', { name: 'Xác nhận GD000011' }));
        expect(calls.some((call) => call.key.startsWith('post'))).toBe(false);
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Xác nhận' }));

        expect(await screen.findByText('Đã xác nhận GD000011 và kích hoạt gói.')).toBeInTheDocument();
    });

    it('báo lý do khi máy chủ từ chối xác nhận', async () => {
        fakeServer({
            ...base,
            'get /api/admin/payments': pageOf([payment()]),
            'post /api/admin/payments/11/confirm': [422, { errors: { payment: ['Giao dịch đã được xử lý (thành công).'] } }],
        });
        const user = userEvent.setup();
        renderAt('/admin/payments');

        await user.click(await screen.findByRole('button', { name: 'Xác nhận GD000011' }));
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Xác nhận' }));

        expect(await screen.findByText('Giao dịch đã được xử lý (thành công).')).toBeInTheDocument();
    });

    it('hủy gói kèm lý do', async () => {
        const calls = fakeServer({
            ...base,
            [subscriptionsUrl]: history([subscription()], { next_type: 'renewal' }),
            'post /api/admin/subscriptions/9/cancel': [200, { data: subscription() }],
        });
        const user = userEvent.setup();
        renderAt('/admin/members/7');

        expect(await screen.findByRole('button', { name: 'Gia hạn gói' })).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Hủy gói' }));
        const dialog = within(screen.getByRole('dialog'));
        await user.type(dialog.getByLabelText('Lý do hủy'), 'Đăng ký nhầm');
        await user.click(dialog.getByRole('button', { name: 'Hủy gói' }));

        expect(await screen.findByText('Đã hủy Gói 1 tháng.')).toBeInTheDocument();
        expect(calls.find((call) => call.key.startsWith('post')).body).toEqual({ reason: 'Đăng ký nhầm' });
    });

    it('tạm ngưng gói đang dùng rồi mở lại sau khi xác nhận', async () => {
        let suspended = false;
        const running = subscription({ state: option('current', 'Đang hiệu lực', 'success'), can_pay: false, can_suspend: true });
        const stopped = subscription({ state: option('suspended', 'Tạm ngưng', 'info'), can_pay: false, suspension: { since: '2026-12-08', reason: 'Đi công tác' } });
        const calls = fakeServer({
            ...base,
            [subscriptionsUrl]: () => (suspended ? history([stopped], { suspended: stopped }) : history([running], { active: [running] })),
            'post /api/admin/subscriptions/9/suspend': () => {
                suspended = true;

                return [200, { data: stopped }];
            },
            'post /api/admin/subscriptions/9/resume': () => {
                suspended = false;

                return [200, { data: running }];
            },
        });
        const user = userEvent.setup();
        renderAt('/admin/members/7');

        await user.click(await screen.findByRole('button', { name: 'Tạm ngưng' }));
        const dialog = within(screen.getByRole('dialog'));
        await user.type(dialog.getByLabelText('Lý do tạm ngưng'), 'Đi công tác');
        await user.click(dialog.getByRole('button', { name: 'Tạm ngưng' }));
        expect(await screen.findByText(/đang tạm ngưng từ 08\/12\/2026/)).toBeInTheDocument();
        // Đang ngưng thì không đăng ký thêm.
        expect(screen.queryByRole('button', { name: 'Đăng ký gói' })).not.toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Mở lại gói' }));
        expect(calls.some((call) => call.key.endsWith('/resume'))).toBe(false);
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Xác nhận' }));
        expect(await screen.findByText('Đã mở lại gói và cộng bù số ngày đã ngưng.')).toBeInTheDocument();
    });

    it('hoàn tiền kèm lý do, chỉ khi máy chủ cho phép', async () => {
        const paid = payment({ status: option('paid', 'Thành công', 'success'), can_confirm: false, can_refund: true });
        const calls = fakeServer({
            ...base,
            'get /api/admin/payments': pageOf([paid, payment({ id: 12, code: 'GD000012', status: option('paid', 'Thành công', 'success'), can_refund: false })]),
            'post /api/admin/payments/11/refund': [200, { data: paid }],
        });
        const user = userEvent.setup();
        renderAt('/admin/payments');

        await user.click(await screen.findByRole('button', { name: 'Hoàn tiền GD000011' }));
        expect(screen.queryByRole('button', { name: 'Hoàn tiền GD000012' })).not.toBeInTheDocument();
        const dialog = within(screen.getByRole('dialog'));
        await user.type(dialog.getByLabelText('Lý do hoàn tiền'), 'Thu nhầm');
        await user.click(dialog.getByRole('button', { name: 'Hoàn tiền' }));

        expect(await screen.findByText('Đã ghi nhận hoàn tiền GD000011.')).toBeInTheDocument();
        expect(calls.find((call) => call.key.startsWith('post')).body).toEqual({ reason: 'Thu nhầm' });
    });

    it('hội viên xem gói và lịch sử của mình, không có nút quản lý', async () => {
        const current = subscription({ state: option('current', 'Đang hiệu lực', 'success'), start_date: '2026-12-08', end_date: '2027-01-06' });
        fakeServer({
            'get /api/auth/me': [200, { data: account({ role: memberRole }) }],
            'get /api/my/subscriptions': history([current], { active: [current] }),
            'get /api/my/payments': pageOf([payment()]),
            'get /api/my/plans': [200, { data: [], methods: { online: [], bank_transfer: null } }],
        });
        renderAt('/my/membership');

        expect(await screen.findByText('Đang hiệu lực')).toBeInTheDocument();
        expect(await screen.findByRole('cell', { name: 'GD000011' })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Gói tập của tôi' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Xác nhận|Hủy gói|Gia hạn/ })).not.toBeInTheDocument();
    });

    it('chặn hội viên vào trang thanh toán quản trị', async () => {
        const calls = fakeServer({ 'get /api/auth/me': [200, { data: account({ role: memberRole }) }] });
        renderAt('/admin/payments');

        expect(await screen.findByText('Bạn không có quyền truy cập trang này.')).toBeInTheDocument();
        expect(calls.some((call) => call.key.includes('/api/admin'))).toBe(false);
    });
});
