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
const history = (records) => pageOf(records, { summary: { today: records.length, inside: 0, forgotten: 0 } });

const visit = (overrides = {}) => ({
    id: 4, checked_in_at: '2026-12-10T08:00:00+07:00', checked_out_at: null, duration_minutes: null,
    state: option('inside', 'Đang tập', 'success'), recorded_by: 'Quản trị', correction: null,
    member: { id: 7, name: 'Hội Viên Bảy', member_code: 'HV000007' }, ...overrides,
});

const found = { id: 7, member_code: 'HV000007', name: 'Hội Viên Bảy', phone: null, status: option('active', 'Đang hoạt động') };

const base = {
    'get /api/auth/me': [200, { data: account() }],
    'get /api/meta': [200, { ...meta, attendance_states: [option('inside', 'Đang tập'), option('forgotten', 'Quên check-out')] }],
    'get /api/admin/attendances': history([]),
    'get /api/admin/members': pageOf([found]),
};

const checkInUrl = 'post /api/admin/members/7/attendances';

const searchMember = async (user) => {
    await user.type(await screen.findByLabelText('Tìm hội viên để check-in'), 'HV000007');
    await user.click(within(screen.getByLabelText('Tìm hội viên để check-in').closest('form')).getByRole('button', { name: 'Tìm' }));
};

afterEach(restoreServer);

describe('Điểm danh', () => {
    it('tìm hội viên, check-in và tải lại danh sách', async () => {
        let checkedIn = false;
        const calls = fakeServer({
            ...base,
            'get /api/admin/attendances': () => history(checkedIn ? [visit()] : []),
            [checkInUrl]: () => {
                checkedIn = true;

                return [201, { data: visit() }];
            },
        });
        const user = userEvent.setup();
        renderAt('/admin/attendances');

        expect(await screen.findByText('Không có lượt điểm danh phù hợp.')).toBeInTheDocument();
        await searchMember(user);
        await user.click(await screen.findByRole('button', { name: 'Check-in HV000007' }));

        expect(await screen.findByText('Đã check-in Hội Viên Bảy (HV000007).')).toBeInTheDocument();
        expect(await screen.findByRole('button', { name: 'Check-out HV000007' })).toBeInTheDocument();
        expect(screen.getByTestId('summary-today')).toHaveTextContent('1');
        expect(calls.find((call) => call.key === 'get /api/admin/members').params).toEqual({ search: 'HV000007' });
    });

    it('hiện lý do máy chủ từ chối check-in', async () => {
        fakeServer({ ...base, [checkInUrl]: [422, { errors: { member: ['Hội viên không có gói tập còn hiệu lực hôm nay.'] } }] });
        const user = userEvent.setup();
        renderAt('/admin/attendances');

        await searchMember(user);
        await user.click(await screen.findByRole('button', { name: 'Check-in HV000007' }));

        expect(await screen.findByText('HV000007: Hội viên không có gói tập còn hiệu lực hôm nay.')).toBeInTheDocument();
    });

    it('check-out một lượt đang tập', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/admin/attendances': history([visit()]),
            'post /api/admin/attendances/4/check-out': [200, { data: visit() }],
        });
        const user = userEvent.setup();
        renderAt('/admin/attendances');

        await user.click(await screen.findByRole('button', { name: 'Check-out HV000007' }));

        expect(await screen.findByText('Đã check-out Hội Viên Bảy.')).toBeInTheDocument();
        expect(calls.some((call) => call.key === 'post /api/admin/attendances/4/check-out')).toBe(true);
    });

    it('đóng lượt quên check-out kèm lý do, hiện lỗi tại trường', async () => {
        let attempts = 0;
        const calls = fakeServer({
            ...base,
            'get /api/admin/attendances': history([visit({ state: option('forgotten', 'Quên check-out', 'warning') })]),
            'patch /api/admin/attendances/4': () => (attempts++ === 0
                ? [422, { errors: { reason: ['Lý do là bắt buộc.'] } }]
                : [200, { data: visit() }]),
        });
        const user = userEvent.setup();
        renderAt('/admin/attendances');

        await user.click(await screen.findByRole('button', { name: 'Nhập giờ ra HV000007' }));
        expect(screen.queryByRole('button', { name: 'Check-out HV000007' })).not.toBeInTheDocument();
        const dialog = within(screen.getByRole('dialog'));
        await user.type(dialog.getByLabelText('Giờ ra'), '2026-12-10T10:00');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));
        expect(await dialog.findByText('Lý do là bắt buộc.')).toBeInTheDocument();

        await user.type(dialog.getByLabelText('Lý do'), 'Quên');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã lưu giờ ra của Hội Viên Bảy.')).toBeInTheDocument();
        expect(calls.filter((call) => call.key.startsWith('patch'))[1].body).toEqual({ checked_out_at: '2026-12-10T10:00', reason: 'Quên' });
    });

    it('lọc theo ngày và trạng thái', async () => {
        const calls = fakeServer(base);
        const user = userEvent.setup();
        renderAt('/admin/attendances');

        await screen.findByRole('option', { name: 'Quên check-out' });
        await user.selectOptions(screen.getByLabelText('Lọc theo trạng thái'), 'forgotten');
        await user.type(screen.getByLabelText('Lọc theo ngày'), '2026-12-09');

        await screen.findByText('Không có lượt điểm danh phù hợp.');
        const last = calls.filter((call) => call.key === 'get /api/admin/attendances').at(-1);
        expect(last.params).toEqual({ page: 1, state: 'forgotten', date: '2026-12-09' });
    });

    it('hội viên xem lịch sử của mình, không có thao tác', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: account({ role: memberRole }) }],
            'get /api/my/attendances': pageOf([visit({
                checked_out_at: '2026-12-10T09:35:00+07:00', duration_minutes: 95,
                state: option('completed', 'Đã về'), member: undefined,
            })]),
        });
        renderAt('/my/attendance');

        expect(await screen.findByText('1 giờ 35 phút')).toBeInTheDocument();
        expect(screen.getByText('Đã về')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Check-/ })).not.toBeInTheDocument();
    });

    it('chặn hội viên vào trang điểm danh của quản trị', async () => {
        const calls = fakeServer({ 'get /api/auth/me': [200, { data: account({ role: memberRole }) }] });
        renderAt('/admin/attendances');

        expect(await screen.findByText(/không có quyền/i)).toBeInTheDocument();
        expect(calls.some((call) => call.key.startsWith('get /api/admin'))).toBe(false);
    });
});
