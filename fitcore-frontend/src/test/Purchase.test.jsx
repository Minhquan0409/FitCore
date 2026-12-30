import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it } from 'vitest';
import App from '../App';
import { account, fakeServer, memberRole, restoreServer } from './fakeServer';

const renderAt = (path) => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

const option = (value, label, color = 'secondary') => ({ value, label, color });
const pageOf = (records, extra = {}) => [200, { data: records, meta: { current_page: 1, last_page: 1, total: records.length }, ...extra }];

const bank = { name: 'Ngân hàng thử', account_number: '000111', account_holder: 'FITCORE TEST' };
const plan = { id: 5, name: 'Gói 1 tháng', category: option('gym', 'Gym'), pt_sessions: null, duration_days: 30, price: '500000.00', benefits: null };

const payment = (overrides = {}) => ({
    id: 11, code: 'GD000011', amount: '500000.00', method: option('vnpay', 'VNPay'), status: option('pending', 'Chờ thanh toán', 'warning'),
    reference: 'VNPAY-GD000011', plan_name: 'Gói 1 tháng', created_at: '2026-12-08T10:00:00+07:00', paid_at: null,
    ...overrides,
});

const order = (overrides = {}) => ({
    id: 9, plan_name: 'Gói 1 tháng', category: option('gym', 'Gym'), class_name: null, pt: null, price: '500000.00', duration_days: 30, type: option('new', 'Đăng ký mới'),
    state: option('pending', 'Chờ thanh toán', 'warning'), start_date: null, end_date: null, payments: [],
    transfer_content: 'FITCORE HV000001 DK9', ...overrides,
});

const history = (pending, summary = {}) => pageOf(pending ? [pending] : [], { summary: { active: [], suspended: null, pending: pending ?? null, next_type: 'new', ...summary } });

const gateways = [option('vnpay', 'VNPay'), option('momo', 'MoMo')];

const base = (pending, methods = { online: gateways, bank_transfer: bank }) => ({
    'get /api/auth/me': [200, { data: account({ role: memberRole }) }],
    'get /api/my/subscriptions': history(pending),
    'get /api/my/payments': pageOf([]),
    'get /api/my/plans': [200, { data: [plan], methods }],
});

/** Máy chủ giả: đơn xuất hiện trong lịch sử sau khi được tạo. */
const ordering = (handlers = {}) => {
    let ordered = false;

    return {
        ...base(),
        'get /api/my/subscriptions': () => history(ordered ? order() : null),
        'post /api/my/subscriptions': () => {
            ordered = true;

            return [201, { data: { id: 9 } }];
        },
        ...handlers,
    };
};

const posts = (calls) => calls.filter((call) => call.key.startsWith('post'));
const paid = (value, label) => [201, { data: payment({ method: option(value, label), status: option('paid', 'Thành công', 'success') }) }];

afterEach(() => {
    restoreServer();
});

describe('Hội viên tự mua gói', () => {
    it('chọn gói chỉ mở trang thanh toán, chưa tạo đơn', async () => {
        const calls = fakeServer(base());
        const user = userEvent.setup();
        renderAt('/my/membership');

        await user.click(await screen.findByRole('link', { name: 'Mua Gói 1 tháng' }));

        expect(await screen.findByText('Chi tiết đơn hàng')).toBeInTheDocument();
        expect(screen.getByText('Người Thử', { selector: 'dd' })).toBeInTheDocument();
        expect(screen.getByTestId('checkout-total')).toHaveTextContent('500.000');
        expect(screen.getByRole('radio', { name: 'VNPay' })).toBeChecked();
        expect(document.body).not.toHaveTextContent(/mô phỏng|giả lập/i);
        expect(posts(calls)).toHaveLength(0);
    });

    it.each([['vnpay', 'VNPay'], ['momo', 'MoMo']])('đặt đơn rồi trả qua cổng %s, không gửi số tiền', async (value, label) => {
        const calls = fakeServer(ordering({ 'post /api/my/subscriptions/9/pay': paid(value, label) }));
        const user = userEvent.setup();
        renderAt('/my/checkout?plan=5');

        await user.click(await screen.findByRole('radio', { name: label }));
        await user.click(screen.getByRole('button', { name: 'Xác nhận & Thanh toán' }));

        expect(await screen.findByText(`Giao dịch GD000011 qua ${label}: Thành công.`)).toBeInTheDocument();
        const [created, charged] = posts(calls);
        expect(created.body).toEqual({ membership_plan_id: 5 });
        expect(Object.keys(charged.body).sort()).toEqual(['idempotency_key', 'method']);
        expect(charged.body.method).toBe(value);
        expect(charged.body.idempotency_key).toHaveLength(32);
    });

    it('thanh toán lỗi sau khi đã tạo đơn thì thử lại không đặt trùng', async () => {
        let attempts = 0;
        const calls = fakeServer(ordering({
            'post /api/my/subscriptions/9/pay': () => (attempts++ === 0
                ? [422, { errors: { method: ['Thanh toán trực tuyến đang tắt.'] } }]
                : paid('vnpay', 'VNPay')),
        }));
        const user = userEvent.setup();
        renderAt('/my/checkout?plan=5');

        await user.click(await screen.findByRole('button', { name: 'Xác nhận & Thanh toán' }));
        expect(await screen.findByText('Thanh toán trực tuyến đang tắt.')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Đặt gói (thanh toán sau)' })).not.toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Xác nhận & Thanh toán' }));

        expect(await screen.findByText('Giao dịch GD000011 qua VNPay: Thành công.')).toBeInTheDocument();
        expect(posts(calls).filter((call) => call.key === 'post /api/my/subscriptions')).toHaveLength(1);
    });

    it('mua Combo khi còn gói Gym thì báo ngày Combo bắt đầu', async () => {
        const combo = { ...plan, category: option('combo', 'Combo'), pt_sessions: 15 };
        fakeServer({ ...base(), 'get /api/my/plans': [200, { data: [combo], methods: { online: gateways, bank_transfer: bank }, combo_starts_on: '2027-01-09' }] });
        renderAt('/my/checkout?plan=5');

        expect(await screen.findByText(/Combo này bắt đầu từ 09\/01\/2027/)).toBeInTheDocument();
    });

    it('đặt gói để thanh toán sau', async () => {
        const calls = fakeServer(ordering());
        const user = userEvent.setup();
        renderAt('/my/checkout?plan=5');

        await user.click(await screen.findByRole('button', { name: 'Đặt gói (thanh toán sau)' }));

        expect(await screen.findByText(/Bạn có thể thanh toán sau/)).toBeInTheDocument();
        expect(await screen.findByText('Đơn chờ thanh toán')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Mua Gói 1 tháng' })).toBeDisabled();
        expect(posts(calls)).toHaveLength(1);
    });

    it('chuyển khoản: tạo đơn để lấy nội dung, rồi gửi mã giao dịch', async () => {
        const calls = fakeServer(ordering({
            'post /api/my/subscriptions/9/bank-transfer': [201, { data: payment({ method: option('bank_transfer', 'Chuyển khoản') }) }],
        }));
        const user = userEvent.setup();
        renderAt('/my/checkout?plan=5');

        await user.click(await screen.findByRole('radio', { name: 'Chuyển khoản' }));
        await user.click(screen.getByRole('button', { name: 'Tạo đơn chuyển khoản' }));
        expect(await screen.findByText('FITCORE HV000001 DK9')).toBeInTheDocument();
        expect(screen.getByText('000111')).toBeInTheDocument();
        await user.type(screen.getByLabelText('Mã giao dịch ngân hàng'), 'FT9');
        await user.click(screen.getByRole('button', { name: 'Tôi đã chuyển khoản' }));

        expect(await screen.findByText(/Đã gửi thông tin chuyển khoản GD000011/)).toBeInTheDocument();
        const body = posts(calls).at(-1).body;
        expect(body).toMatchObject({ reference: 'FT9' });
        expect(body).not.toHaveProperty('amount');
    });

    it('đơn đang chờ: mở trang thanh toán từ trang gói tập', async () => {
        fakeServer(base(order()));
        const user = userEvent.setup();
        renderAt('/my/membership');

        await user.click(await screen.findByRole('button', { name: 'Thanh toán ngay' }));

        const summary = (await screen.findByText('Chi tiết đơn hàng')).closest('section');
        expect(within(summary).getByText('Gói 1 tháng')).toBeInTheDocument();
        expect(within(summary).queryByRole('button', { name: 'Đặt gói (thanh toán sau)' })).not.toBeInTheDocument();
    });

    it('chỉ hiện cách thanh toán đã cấu hình', async () => {
        fakeServer(base(order(), { online: [], bank_transfer: null }));
        renderAt('/my/checkout');

        expect(await screen.findByText(/vui lòng thanh toán tại quầy/)).toBeInTheDocument();
        expect(screen.queryByRole('radio')).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Xác nhận & Thanh toán' })).not.toBeInTheDocument();
    });

    it('đang chờ quầy xác nhận thì không cho trả hay hủy', async () => {
        const waiting = payment({ method: option('bank_transfer', 'Chuyển khoản'), reference: 'FT9' });
        fakeServer(base(order({ payments: [waiting] })));
        const view = renderAt('/my/membership');

        expect(await screen.findByText(/đang chờ quầy xác nhận/)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Hủy đơn' })).not.toBeInTheDocument();
        view.unmount();

        renderAt('/my/checkout');
        expect(await screen.findByText(/đang chờ quầy xác nhận/)).toBeInTheDocument();
        expect(screen.queryByRole('radio')).not.toBeInTheDocument();
    });

    it('không cho thanh toán khi gói đang tạm ngưng hoặc không có gì để trả', async () => {
        fakeServer({ ...base(), 'get /api/my/subscriptions': history(null, { suspended: order() }) });
        const view = renderAt('/my/checkout?plan=5');
        expect(await screen.findByText(/đang tạm ngưng/)).toBeInTheDocument();
        view.unmount();

        fakeServer(base());
        renderAt('/my/checkout?plan=999');
        expect(await screen.findByText(/Không có đơn nào cần thanh toán/)).toBeInTheDocument();
    });
});
