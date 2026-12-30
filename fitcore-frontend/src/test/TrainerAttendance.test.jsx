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

const statuses = [
    { value: 'present', label: 'Đúng giờ', color: 'success', symbol: '✓' },
    { value: 'late', label: 'Đi muộn', color: 'warning', symbol: 'M' },
];

const grid = (records = {}, overrides = {}) => [200, {
    data: {
        month: '2026-11',
        locked: false,
        late_after: '08:15',
        days: [
            { date: '2026-11-01', day: 1, sunday: true, future: false },
            { date: '2026-11-02', day: 2, sunday: false, future: false },
        ],
        statuses,
        trainers: [{ id: 9, trainer_code: 'PT000009', name: 'HLV Một', records, work_days: Object.keys(records).length, late_days: 0, absent_days: 0, missing_days: 1 }],
        ...overrides,
    },
}];
const late = { '2026-11-02': { status: 'late', check_in: '08:30', note: null } };
const base = { 'get /api/auth/me': [200, { data: account() }] };

afterEach(restoreServer);

describe('Bảng chấm công', () => {
    it('Admin bấm một ô để chấm kèm giờ vào', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/admin/trainer-attendances': grid(),
            'put /api/admin/trainer-attendances/9': grid(late),
        });
        const user = userEvent.setup();
        renderAt('/admin/trainer-attendance?month=2026-11');

        await user.click(await screen.findByRole('button', { name: 'HLV Một ngày 02/11/2026: chưa chấm' }));
        const dialog = screen.getByRole('dialog');
        await user.type(within(dialog).getByLabelText('Giờ vào (không bắt buộc)'), '08:30');
        await user.click(within(dialog).getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByRole('button', { name: 'HLV Một ngày 02/11/2026: Đi muộn' })).toHaveTextContent('M');
        expect(calls.find((call) => call.key === 'get /api/admin/trainer-attendances').params).toEqual({ month: '2026-11' });
        expect(calls.find((call) => call.key === 'put /api/admin/trainer-attendances/9').body)
            .toEqual({ date: '2026-11-02', status: 'present', check_in: '08:30', note: null });
    });

    it('Admin chấm đúng giờ cho cả ngày sau khi xác nhận', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/admin/trainer-attendances': grid(),
            'post /api/admin/trainer-attendances/mark-day': grid({ '2026-11-02': { status: 'present', check_in: null, note: null } }),
        });
        const user = userEvent.setup();
        renderAt('/admin/trainer-attendance?month=2026-11');

        await user.click(await screen.findByRole('button', { name: 'Chấm cả ngày 02/11/2026' }));
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Chấm đúng giờ' }));

        expect(await screen.findByRole('button', { name: 'HLV Một ngày 02/11/2026: Đúng giờ' })).toBeInTheDocument();
        expect(calls.find((call) => call.key === 'post /api/admin/trainer-attendances/mark-day').body).toEqual({ date: '2026-11-02' });
    });

    it('tháng đã duyệt lương thì chỉ xem', async () => {
        fakeServer({ ...base, 'get /api/admin/trainer-attendances': grid(late, { locked: true }) });
        renderAt('/admin/trainer-attendance?month=2026-11');

        expect(await screen.findByText('Lương tháng này đã duyệt nên bảng chấm công chỉ xem.')).toBeInTheDocument();
        expect(screen.getByTitle('Đi muộn')).toHaveTextContent('M');
        expect(screen.queryByRole('button', { name: /HLV Một ngày/ })).not.toBeInTheDocument();
    });
});
