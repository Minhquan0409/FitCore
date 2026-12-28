import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it } from 'vitest';
import App from '../App';
import { account, fakeServer, meta, restoreServer } from './fakeServer';

const renderAt = (path) => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

const option = (value, label, color = 'secondary') => ({ value, label, color });
const pageOf = (records, extra = {}) => [200, { data: records, meta: { current_page: 1, last_page: 1, total: records.length }, ...extra }];
const posts = (calls) => calls.filter((call) => call.key.startsWith('post'));

const trainer = account({ role: option('trainer', 'Huấn luyện viên') });

const appointment = (overrides = {}) => ({
    id: 4, starts_at: '2026-12-10T09:00:00+07:00', ends_at: '2026-12-10T10:00:00+07:00', duration_minutes: 60,
    member: { id: 7, name: 'Hội Viên Bảy', member_code: 'HV000007' }, trainer_name: 'HLV Một',
    status: option('scheduled', 'Đã lên lịch', 'primary'), cancel_reason: null, refunded: false, note: null,
    can_confirm: true, can_cancel: true, ...overrides,
});

const member = (overrides = {}) => ({
    id: 7, member_code: 'HV000007', name: 'Hội Viên Bảy', trainer_name: 'HLV Một', total: 5, used: 3, remaining: 2,
    scheduled: 1, end_date: '2026-12-15', expiring_soon: true, can_schedule: true, ...overrides,
});

const ptMeta = { ...meta, pt_appointment_statuses: [option('scheduled', 'Đã lên lịch')], pt_durations: [30, 60, 90] };

const staffApi = (user, handlers = {}) => ({
    'get /api/auth/me': [200, { data: user }],
    'get /api/meta': [200, ptMeta],
    'get /api/staff/pt-appointments': pageOf([appointment()], { overdue_count: 0 }),
    'get /api/staff/pt-members': pageOf([member()]),
    ...handlers,
});

afterEach(restoreServer);

describe('Lịch PT', () => {
    it('hoàn thành phải xác nhận rồi mới gửi', async () => {
        const calls = fakeServer(staffApi(trainer, {
            'post /api/staff/pt-appointments/4/complete': [200, { data: appointment() }],
        }));
        const user = userEvent.setup();
        renderAt('/pt-schedule');

        await user.click(await screen.findByRole('button', { name: /^Hoàn thành Hội Viên Bảy/ }));
        expect(posts(calls)).toHaveLength(0);
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Hoàn thành' }));

        expect(await screen.findByText('Đã hoàn thành buổi tập và trừ một buổi PT.')).toBeInTheDocument();
        expect(posts(calls)[0].key).toBe('post /api/staff/pt-appointments/4/complete');
        expect(screen.queryByLabelText('Lọc theo huấn luyện viên')).not.toBeInTheDocument();
    });

    it('vắng mặt nói rõ không trừ buổi và hiện lỗi của máy chủ', async () => {
        fakeServer(staffApi(trainer, {
            'post /api/staff/pt-appointments/4/absent': [422, { errors: { appointment: ['Lịch này đã được xử lý.'] } }],
        }));
        const user = userEvent.setup();
        renderAt('/pt-schedule');

        await user.click(await screen.findByRole('button', { name: /^Vắng mặt Hội Viên Bảy/ }));
        const dialog = within(screen.getByRole('dialog'));
        expect(dialog.getByText('Hội viên không bị trừ buổi.')).toBeInTheDocument();
        await user.click(dialog.getByRole('button', { name: 'Ghi vắng' }));

        expect(await screen.findByText('Lịch này đã được xử lý.')).toBeInTheDocument();
    });

    it('buổi chưa bắt đầu chỉ hủy được, kèm lý do', async () => {
        const calls = fakeServer(staffApi(trainer, {
            'get /api/staff/pt-appointments': pageOf([appointment({ can_confirm: false })], { overdue_count: 0 }),
            'post /api/staff/pt-appointments/4/cancel': [200, { data: appointment() }],
        }));
        const user = userEvent.setup();
        renderAt('/pt-schedule');

        await user.click(await screen.findByRole('button', { name: /^Hủy lịch Hội Viên Bảy/ }));
        expect(screen.queryByRole('button', { name: /^Hoàn thành/ })).not.toBeInTheDocument();
        const dialog = within(screen.getByRole('dialog'));
        await user.type(dialog.getByLabelText('Lý do'), 'Bận việc');
        await user.click(dialog.getByRole('button', { name: 'Hủy lịch' }));

        expect(await screen.findByText(/Đã hủy lịch/)).toBeInTheDocument();
        expect(posts(calls)[0].body).toEqual({ reason: 'Bận việc' });
    });

    it('đặt lịch từ danh sách hội viên còn buổi', async () => {
        const calls = fakeServer(staffApi(trainer, {
            'post /api/staff/pt-appointments': [201, { data: appointment() }],
        }));
        const user = userEvent.setup();
        renderAt('/pt-schedule');

        expect(await screen.findByText('Sắp hết hạn')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Đặt lịch Hội Viên Bảy' }));
        const dialog = within(screen.getByRole('dialog'));
        await user.type(dialog.getByLabelText('Giờ bắt đầu'), '2026-12-12T09:00');
        await user.selectOptions(dialog.getByLabelText('Thời lượng'), '90');
        await user.click(dialog.getByRole('button', { name: 'Đặt lịch' }));

        expect(await screen.findByText('Đã đặt lịch cho Hội Viên Bảy.')).toBeInTheDocument();
        expect(posts(calls)[0].body).toEqual({ starts_at: '2026-12-12T09:00', duration_minutes: '90', note: '', member_id: 7 });
    });

    it('Admin lọc theo huấn luyện viên và xem được các buổi chưa xác nhận', async () => {
        const calls = fakeServer(staffApi(account(), {
            'get /api/staff/pt-appointments': pageOf([appointment()], { overdue_count: 2 }),
            'get /api/admin/trainers/options': [200, { data: [{ id: 3, name: 'HLV Một' }] }],
        }));
        const user = userEvent.setup();
        renderAt('/pt-schedule');

        expect(await screen.findByText('2 buổi đã qua giờ mà chưa xác nhận.')).toBeInTheDocument();
        expect(screen.getByLabelText('Lọc theo huấn luyện viên')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Xem các buổi này' }));

        expect(await screen.findByRole('button', { name: 'Quay lại lịch' })).toBeInTheDocument();
        expect(calls.filter((call) => call.key === 'get /api/staff/pt-appointments').at(-1).params.overdue).toBe(1);
    });

    it('hội viên xem lịch hẹn của mình, không có nút thao tác', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: account({ role: option('member', 'Hội viên') }) }],
            'get /api/meta': [200, ptMeta],
            'get /api/my/pt-appointments': pageOf([appointment({ status: option('absent', 'Vắng mặt', 'danger') })]),
        });
        renderAt('/my/membership');

        expect(await screen.findByText('Lịch hẹn PT của tôi')).toBeInTheDocument();
        expect(await screen.findByText('Vắng mặt')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /^Hủy lịch/ })).not.toBeInTheDocument();
    });
});
