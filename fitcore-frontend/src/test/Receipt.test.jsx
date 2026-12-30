import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import App from '../App';
import { account, fakeServer, memberRole, meta, restoreServer } from './fakeServer';

const renderAt = (path) => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

const receipt = (overrides = {}) => ({
    gym: { name: 'FITCORE GYM CENTER', address: '87 Lĩnh Nam, Hà Nội', phone: '0967650576' },
    code: 'GD000011', paid_at: '2026-12-08T09:00:00+07:00', refunded_at: null,
    member: { name: 'Hội Viên Bảy', member_code: 'HV000007', phone: null },
    plan_name: 'Gói 1 tháng', duration_days: 30, pt_sessions: null, start_date: '2026-12-08', end_date: '2027-01-06',
    method: 'Tiền mặt', reference: null, amount: '500000.00', amount_in_words: 'Năm trăm nghìn đồng', ...overrides,
});

const server = (data) => fakeServer({
    'get /api/auth/me': [200, { data: account({ role: memberRole }) }],
    'get /api/meta': [200, meta],
    'get /api/payments/11/receipt': data,
});

afterEach(() => {
    restoreServer();
    vi.restoreAllMocks();
});

describe('Phiếu thu', () => {
    it('hiển thị phiếu và gọi hộp thoại in', async () => {
        server([200, { data: receipt() }]);
        const print = vi.spyOn(window, 'print').mockImplementation(() => {});
        const user = userEvent.setup();
        renderAt('/payments/11/receipt');

        expect(await screen.findByRole('heading', { name: 'PHIẾU THU' })).toBeInTheDocument();
        expect(screen.getByText('FITCORE GYM CENTER')).toBeInTheDocument();
        expect(screen.getByText('Năm trăm nghìn đồng')).toBeInTheDocument();
        expect(screen.getByText('08/12/2026 – 06/01/2027')).toBeInTheDocument();
        expect(screen.queryByText('Số điện thoại')).not.toBeInTheDocument();
        expect(screen.queryByText(/ĐÃ HOÀN TIỀN/)).not.toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'In / Lưu PDF' }));
        expect(print).toHaveBeenCalledOnce();
    });

    it('giải thích hạn PT được cộng nối sau gói trước', async () => {
        server([200, { data: receipt({ extended_from: { plan_name: 'PT 15 buổi', end_date: '2027-02-11' } }) }]);
        renderAt('/payments/11/receipt');

        expect(await screen.findByText(/cộng nối sau gói PT 15 buổi \(hết hạn 11\/02\/2027\)/)).toBeInTheDocument();
    });

    it('đánh dấu phiếu đã hoàn tiền', async () => {
        server([200, { data: receipt({ refunded_at: '2026-12-10T10:00:00+07:00', start_date: null, end_date: null }) }]);
        renderAt('/payments/11/receipt');

        expect(await screen.findByText('ĐÃ HOÀN TIỀN ngày 10/12/2026')).toBeInTheDocument();
    });

    it('báo lỗi và không cho in khi không có phiếu', async () => {
        server([404, {}]);
        renderAt('/payments/11/receipt');

        expect(await screen.findByText('Không tìm thấy dữ liệu.')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'In / Lưu PDF' })).not.toBeInTheDocument();
    });
});
