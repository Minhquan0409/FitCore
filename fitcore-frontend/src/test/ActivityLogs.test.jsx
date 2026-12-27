import { render, screen, within } from '@testing-library/react';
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

const log = {
    id: 7,
    at: '2026-12-10T09:30:00+07:00',
    actor: { name: 'Quản Trị', email: 'admin@fitcore.test' },
    action: 'plan.updated',
    action_label: 'Sửa gói tập',
    subject: 'Gym 1 tháng',
    changes: [{ label: 'Giá', before: '500.000 đ', after: '600.000 đ' }],
    reason: null,
    ip_address: '127.0.0.1',
};

const page = (rows) => ({
    data: rows,
    meta: { current_page: 1, last_page: 1, total: rows.length },
    groups: [{ value: 'plan', label: 'Gói tập' }],
});

const base = {
    'get /api/auth/me': [200, { data: account() }],
    'get /api/meta': [200, meta],
    'get /api/admin/activity-logs': [200, page([log])],
};

afterEach(restoreServer);

describe('Nhật ký thao tác', () => {
    it('hiện danh sách và mở được chi tiết trước, sau', async () => {
        fakeServer(base);
        const user = userEvent.setup();
        renderAt('/admin/activity-logs');

        expect(await screen.findByRole('cell', { name: 'Sửa gói tập' })).toBeInTheDocument();
        expect(screen.getByRole('cell', { name: 'Gym 1 tháng' })).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Chi tiết' }));

        const dialog = screen.getByRole('dialog');
        expect(within(dialog).getByRole('cell', { name: '500.000 đ' })).toBeInTheDocument();
        expect(within(dialog).getByRole('cell', { name: '600.000 đ' })).toBeInTheDocument();
        expect(within(dialog).getByText('127.0.0.1')).toBeInTheDocument();
    });

    it('gửi bộ lọc lên máy chủ', async () => {
        const calls = fakeServer(base);
        const user = userEvent.setup();
        renderAt('/admin/activity-logs');

        await screen.findByRole('cell', { name: 'Sửa gói tập' });
        await user.selectOptions(screen.getByLabelText('Lọc theo nhóm thao tác'), 'plan');
        await user.type(screen.getByLabelText('Từ ngày'), '2026-12-01');

        await vi.waitFor(() => expect(calls.at(-1).params).toEqual({ page: 1, group: 'plan', from: '2026-12-01' }));
    });

    it('báo khi chưa có thao tác nào', async () => {
        fakeServer({ ...base, 'get /api/admin/activity-logs': [200, page([])] });
        renderAt('/admin/activity-logs');

        expect(await screen.findByText('Không có thao tác phù hợp.')).toBeInTheDocument();
    });

    it('chặn hội viên và không gọi API nhật ký', async () => {
        const calls = fakeServer({ ...base, 'get /api/auth/me': [200, { data: account({ role: memberRole }) }] });
        renderAt('/admin/activity-logs');

        await vi.waitFor(() => expect(calls.some((call) => call.key === 'get /api/auth/me')).toBe(true));
        expect(screen.queryByRole('link', { name: /Nhật ký/ })).not.toBeInTheDocument();
        expect(calls.some((call) => call.key === 'get /api/admin/activity-logs')).toBe(false);
    });
});
