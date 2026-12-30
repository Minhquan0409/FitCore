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
    'get /api/admin/pt-schedules': pageOf([]),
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

    it('vắng mặt nói rõ sẽ trừ buổi và hiện lỗi của máy chủ', async () => {
        fakeServer(staffApi(trainer, {
            'post /api/staff/pt-appointments/4/absent': [422, { errors: { appointment: ['Lịch này đã được xử lý.'] } }],
        }));
        const user = userEvent.setup();
        renderAt('/pt-schedule');

        await user.click(await screen.findByRole('button', { name: /^Vắng mặt Hội Viên Bảy/ }));
        const dialog = within(screen.getByRole('dialog'));
        expect(dialog.getByText('Vắng không báo trước: hội viên bị trừ một buổi PT.')).toBeInTheDocument();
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

    it('đặt lịch bù cho buổi hội viên đã báo nghỉ', async () => {
        const calls = fakeServer(staffApi(trainer, {
            'get /api/staff/pt-appointments': pageOf([appointment({ status: option('cancelled', 'Đã hủy'), can_confirm: false, can_cancel: false, needs_makeup: true, can_schedule_makeup: true })], { overdue_count: 0, makeup_count: 1 }),
            'post /api/staff/pt-appointments': [201, { data: appointment() }],
        }));
        const user = userEvent.setup();
        renderAt('/pt-schedule');

        expect(await screen.findByText('1 buổi hội viên đã báo nghỉ, cần xếp dạy bù.')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: /^Đặt lịch bù Hội Viên Bảy/ }));
        const dialog = within(screen.getByRole('dialog'));
        await user.type(dialog.getByLabelText('Giờ bắt đầu'), '2026-12-12T09:00');
        await user.click(dialog.getByRole('button', { name: 'Đặt lịch' }));

        expect(await screen.findByText('Đã đặt lịch bù cho Hội Viên Bảy.')).toBeInTheDocument();
        expect(posts(calls)[0].body).toMatchObject({ member_id: 7, makeup_of_id: 4 });
    });

    it('Admin phân người dạy thay cho một buổi', async () => {
        const calls = fakeServer(staffApi(account(), {
            'get /api/staff/pt-appointments': pageOf([appointment({ can_substitute: true })], { overdue_count: 0 }),
            'get /api/admin/trainers/options': [200, { data: [{ id: 3, name: 'HLV Một' }, { id: 5, name: 'HLV Hai' }] }],
            'post /api/admin/pt-appointments/4/substitute': [200, { data: appointment() }],
        }));
        const user = userEvent.setup();
        renderAt('/pt-schedule');

        await user.click(await screen.findByRole('button', { name: /^Đổi người dạy Hội Viên Bảy/ }));
        const dialog = within(screen.getByRole('dialog'));
        await dialog.findByRole('option', { name: 'HLV Hai' });
        // Người đang dạy buổi này không nằm trong danh sách chọn.
        expect(dialog.queryByRole('option', { name: 'HLV Một' })).not.toBeInTheDocument();
        await user.selectOptions(dialog.getByLabelText('Người dạy'), '5');
        await user.type(dialog.getByLabelText('Lý do'), 'Bị ốm');
        await user.click(dialog.getByRole('button', { name: 'Đổi HLV' }));

        expect(await screen.findByText('Đã đổi người dạy và thông báo cho các bên.')).toBeInTheDocument();
        expect(posts(calls)[0].body).toEqual({ trainer_id: '5', reason: 'Bị ốm' });
    });

    it('người dạy thay thấy tên HLV chính và không mở được hồ sơ hội viên', async () => {
        fakeServer(staffApi(trainer, {
            'get /api/staff/pt-appointments': pageOf([appointment({ substitute_for: 'HLV Chính', can_view_member: false })], { overdue_count: 0 }),
            'get /api/staff/pt-members': pageOf([]),
        }));
        renderAt('/pt-schedule');

        expect(await screen.findByText('Dạy thay cho HLV Chính')).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: 'Hội Viên Bảy' })).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: /^Hoàn thành/ })).toBeInTheDocument();
    });

    it('Admin xem trước rồi duyệt yêu cầu lịch cố định', async () => {
        const calls = fakeServer(staffApi(account(), {
            'get /api/admin/trainers/options': [200, { data: [] }],
            'get /api/admin/pt-schedules': pageOf([schedule()]),
            'get /api/admin/pt-schedules/9/preview': [200, { data: { count: 15, first: '2026-12-14', last: '2027-01-15', conflicts: [] } }],
            'post /api/admin/pt-schedules/9/approve': [200, { data: { count: 15, first: '2026-12-14', last: '2027-01-15', conflicts: [] } }],
        }));
        const user = userEvent.setup();
        renderAt('/pt-schedule');

        await user.click(await screen.findByRole('button', { name: 'Duyệt lịch của Hội Viên Bảy' }));
        const dialog = within(screen.getByRole('dialog'));
        expect(await dialog.findByText(/Xếp được 15 buổi/)).toBeInTheDocument();
        await user.click(dialog.getByRole('button', { name: 'Duyệt và xếp lịch' }));

        expect(await screen.findByText('Đã duyệt và xếp 15 buổi.')).toBeInTheDocument();
        expect(posts(calls)[0].key).toBe('post /api/admin/pt-schedules/9/approve');
    });
});

const schedule = () => ({
    id: 9, member: { id: 7, name: 'Hội Viên Bảy', member_code: 'HV000007' }, trainer_name: 'HLV Một', weekdays: [1, 3, 5],
    start_time: '09:00', duration_minutes: 60, starts_on: '2026-12-14', summary: 'Thứ 2, Thứ 4, Thứ 6 lúc 09:00 (60 phút)',
    status: option('pending', 'Chờ duyệt', 'warning'), note: null, reject_reason: null,
});

const memberApi = (handlers = {}) => ({
    'get /api/auth/me': [200, { data: account({ role: option('member', 'Hội viên') }) }],
    'get /api/meta': [200, ptMeta],
    'get /api/my/pt-schedule': [200, { data: { trainer_name: 'HLV Một', current: null, pending: null, rejected: null, days_per_week: 3 } }],
    'get /api/my/pt-appointments': pageOf([appointment({ can_report_absence: true, report_deducts: true })], { notice_hours: 6 }),
    'get /api/my/pt-sessions': [200, { data: [], meta: { current_page: 1, last_page: 1, total: 0 }, balance: { remaining: 5, packages: [] } }],
    ...handlers,
});

describe('Lịch PT của hội viên', () => {
    it('báo nghỉ trễ được cảnh báo trừ buổi trước khi gửi', async () => {
        const calls = fakeServer(memberApi({
            'post /api/my/pt-appointments/4/report-absence': [200, { data: appointment({ status: option('absent', 'Vắng mặt', 'danger') }) }],
        }));
        const user = userEvent.setup();
        renderAt('/my/pt');

        await user.click((await screen.findAllByRole('button', { name: /^Báo nghỉ/ }))[0]);
        const dialog = within(screen.getByRole('dialog'));
        expect(dialog.getByText('Còn từ 6 tiếng trở xuống nên bạn sẽ bị trừ 1 buổi.')).toBeInTheDocument();
        expect(posts(calls)).toHaveLength(0);
        await user.click(dialog.getByRole('button', { name: 'Vẫn báo nghỉ' }));

        expect(await screen.findByText('Đã ghi báo nghỉ. Do báo trễ nên buổi này bị trừ.')).toBeInTheDocument();
        expect(screen.getByTestId('pt-remaining')).toHaveTextContent('5 buổi');
        expect(screen.queryByRole('button', { name: 'Ghi nhận buổi tập' })).not.toBeInTheDocument();
    });

    it('chỉ chọn được ba ngày và phải kiểm tra trước khi gửi yêu cầu', async () => {
        const calls = fakeServer(memberApi({
            'post /api/my/pt-schedule/preview': [200, { data: { count: 5, first: '2026-12-14', last: '2026-12-23', conflicts: [{ date: '2026-12-16', reason: 'Huấn luyện viên đã có lịch PT trùng giờ.' }] } }],
            'post /api/my/pt-schedule': [201, { data: schedule() }],
        }));
        const user = userEvent.setup();
        renderAt('/my/pt');

        await user.click(await screen.findByRole('button', { name: 'Xin lịch cố định' }));
        for (const day of ['T2', 'T4', 'T6']) {
            await user.click(screen.getByRole('button', { name: day }));
        }
        expect(screen.getByRole('button', { name: 'CN' })).toBeDisabled();
        expect(screen.getByRole('button', { name: 'Gửi yêu cầu' })).toBeDisabled();

        await user.type(screen.getByLabelText('Giờ tập'), '09:00');
        await user.click(screen.getByRole('button', { name: 'Kiểm tra HLV rảnh' }));
        expect(await screen.findByText(/Xếp được 5 buổi/)).toBeInTheDocument();
        expect(screen.getByText(/Bỏ qua 16\/12\/2026/)).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Gửi yêu cầu' }));

        expect(await screen.findByText('Đã gửi yêu cầu. Bạn sẽ nhận thông báo khi được duyệt.')).toBeInTheDocument();
        expect(posts(calls).at(-1).body).toMatchObject({ weekdays: [1, 3, 5], start_time: '09:00', duration_minutes: '60' });
    });
});
