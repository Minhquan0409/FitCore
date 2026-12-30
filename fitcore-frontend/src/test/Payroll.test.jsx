import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it } from 'vitest';
import App from '../App';
import { account, fakeServer, restoreServer } from './fakeServer';

const renderAt = (path) => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

const option = (value, label, color = 'secondary') => ({ value, label, color });
const admin = account();
const trainerUser = account({ id: 2, name: 'HLV Một', role: option('trainer', 'Huấn luyện viên') });
const draft = option('draft', 'Nháp', 'warning');
const approved = option('approved', 'Đã duyệt', 'success');

const row = (overrides = {}) => ({
    trainer_id: 9, trainer_code: 'PT000009', name: 'HLV Một',
    work_days: null, late_days: 0, absent_days: 0, missing_days: 25,
    base_salary: 7000000, salary_by_days: 0, allowance: 0, pt_count: 20, pt_amount: 2000000,
    class_count: 20, teaching_amount: 2080000, on_time_count: 19, on_time_amount: 570000,
    attendance_bonus: 0, deduction_amount: 0, total: 4650000,
    ...overrides,
});
const filled = row({ work_days: 25, missing_days: 0, late_days: 1, salary_by_days: 6730769, allowance: 500000, attendance_bonus: 250000, total: 12130769 });
const sheet = (rows, payroll = {}) => [200, {
    data: { id: 3, month: '2026-11', label: '11/2026', standard_days: 26, status: draft, ended: true, approved_at: null, approved_by: null, total: null, ...payroll },
    rows,
    total: rows.reduce((sum, item) => sum + item.total, 0),
    warnings: rows.some((item) => item.missing_days > 0) ? ['1 huấn luyện viên còn ngày chưa chấm công.'] : [],
}];
const lines = [200, { data: { pt_sessions: [], class_sessions: [], deductions: [] } }];

afterEach(restoreServer);

describe('Bảng lương', () => {
    const base = { 'get /api/auth/me': [200, { data: admin }] };

    it('Admin thấy người còn thiếu công và mở được bảng chấm công đúng tháng', async () => {
        fakeServer({ ...base, 'get /api/admin/payrolls/3': sheet([row()]) });
        renderAt('/admin/payrolls/3');

        expect(await screen.findByText('1 huấn luyện viên còn ngày chưa chấm công.')).toBeInTheDocument();
        expect(screen.getByText('Thiếu 25 ngày')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Bảng chấm công tháng 11/2026' })).toHaveAttribute('href', '/admin/trainer-attendance?month=2026-11');
    });

    it('Admin duyệt đúng tổng đang thấy', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/admin/payrolls/3': sheet([filled]),
            'post /api/admin/payrolls/3/approve': sheet([filled], { status: approved, approved_by: 'Quản trị' }),
        });
        const user = userEvent.setup();
        renderAt('/admin/payrolls/3');

        expect(await screen.findByText('25 / 1 / 0')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Duyệt bảng lương' }));
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Duyệt' }));

        expect(await screen.findByText('Đã duyệt')).toBeInTheDocument();
        expect(calls.find((call) => call.key === 'post /api/admin/payrolls/3/approve').body).toEqual({ expected_total: 12130769 });
    });

    it('huấn luyện viên xem phiếu đã duyệt của mình kèm từng khoản', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: trainerUser }],
            'get /api/trainer/payslips': [200, {
                data: [{ ...filled, payroll_id: 3, label: '11/2026', standard_days: 26 }],
                meta: { current_page: 1, last_page: 1, total: 1 },
            }],
            'get /api/trainer/payslips/3': lines,
        });
        const user = userEvent.setup();
        renderAt('/trainer/payslips');

        await user.click(await screen.findByRole('button', { name: 'Chi tiết lương tháng 11/2026' }));

        const dialog = screen.getByRole('dialog');
        expect(within(dialog).getByText(/Lương theo công .*7\.000\.000.*25\/26 ngày/)).toBeInTheDocument();
        expect(await within(dialog).findByText('Không có buổi PT.')).toBeInTheDocument();
    });

    it('huấn luyện viên không mở được trang lương của Admin', async () => {
        fakeServer({ 'get /api/auth/me': [200, { data: trainerUser }] });
        renderAt('/admin/payrolls');

        expect(await screen.findByText(/không có quyền/i)).toBeInTheDocument();
    });
});
