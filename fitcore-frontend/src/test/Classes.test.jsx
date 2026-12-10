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

const admin = account();
const trainerUser = account({ id: 2, name: 'HLV Một', role: option('trainer', 'Huấn luyện viên') });
const memberUser = account({ id: 3, name: 'Hội Viên Ba', role: memberRole });

const scheduled = option('scheduled', 'Đã lên lịch', 'success');
const cancelledStatus = option('cancelled', 'Đã hủy');
const bookedStatus = option('booked', 'Đã đặt', 'success');

const session = (overrides = {}) => ({
    id: 5,
    gym_class: { id: 1, name: 'Yoga' },
    trainer: { id: 9, name: 'HLV Một' },
    starts_at: '2026-12-12T09:00:00+07:00',
    ends_at: '2026-12-12T10:00:00+07:00',
    room: 'Phòng 1',
    capacity: 10,
    booked_count: 3,
    status: scheduled,
    open: true,
    ...overrides,
});

const metaResponse = [200, {
    catalog_statuses: [option('active', 'Đang áp dụng', 'success'), option('inactive', 'Ngừng áp dụng')],
    class_session_statuses: [scheduled, cancelledStatus],
    gym_classes: [{ value: 1, label: 'Yoga' }, { value: 2, label: 'Zumba' }],
}];

const posts = (calls, verb = 'post') => calls.filter((call) => call.key.startsWith(verb));

afterEach(restoreServer);

describe('Lớp học của hội viên', () => {
    const base = { 'get /api/auth/me': [200, { data: memberUser }], 'get /api/meta': metaResponse };
    const mine = (overrides = {}) => ({
        id: 31,
        status: bookedStatus,
        booked_at: '2026-12-10T08:00:00+07:00',
        cancelled_at: null,
        can_cancel: true,
        session: {
            id: 5, gym_class: 'Yoga', trainer: 'HLV Một', starts_at: '2026-12-12T09:00:00+07:00', ends_at: '2026-12-12T10:00:00+07:00',
            room: 'Phòng 1', status: scheduled, cancel_deadline: '2026-12-12T07:00:00+07:00',
        },
        ...overrides,
    });

    it('đặt được thì có nút, không đặt được thì hiện lý do thật từ máy chủ', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/my/class-sessions': () => pageOf([
                { ...session(), my_booking_id: null, can_book: true, unavailable_reason: null },
                { ...session({ id: 6, gym_class: { id: 2, name: 'Zumba' } }), my_booking_id: null, can_book: false, unavailable_reason: 'Cần có gói Zumba còn hiệu lực vào ngày học.' },
                { ...session({ id: 7, starts_at: '2026-12-13T09:00:00+07:00', ends_at: '2026-12-13T10:00:00+07:00' }), my_booking_id: 40, can_book: false, unavailable_reason: 'Bạn đã đặt chỗ buổi này.' },
            ]),
            'post /api/my/class-sessions/5/bookings': [201, { data: mine() }],
        });
        const user = userEvent.setup();
        renderAt('/my/classes');

        expect(await screen.findByText('Cần có gói Zumba còn hiệu lực vào ngày học.')).toBeInTheDocument();
        expect(screen.getByText('Đã đặt')).toBeInTheDocument();
        expect(screen.getAllByRole('button', { name: /^Đặt chỗ / })).toHaveLength(1);

        await user.click(screen.getByRole('button', { name: /^Đặt chỗ Yoga/ }));

        expect(await screen.findByText(/Đã đặt chỗ Yoga 12\/12\/2026/)).toBeInTheDocument();
        expect(posts(calls)).toHaveLength(1);
        // Danh sách được tải lại sau khi đặt.
        expect(calls.filter((call) => call.key === 'get /api/my/class-sessions').length).toBeGreaterThan(1);
    });

    it('hiện lý do máy chủ từ chối khi đặt (đủ chỗ, trùng giờ…)', async () => {
        fakeServer({
            ...base,
            'get /api/my/class-sessions': pageOf([{ ...session(), my_booking_id: null, can_book: true, unavailable_reason: null }]),
            'post /api/my/class-sessions/5/bookings': [422, { errors: { session: ['Buổi học đã đủ chỗ.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/my/classes');

        await user.click(await screen.findByRole('button', { name: /^Đặt chỗ Yoga/ }));

        expect(await screen.findByText('Buổi học đã đủ chỗ.')).toBeInTheDocument();
    });

    it('lọc lịch theo bộ môn lấy từ máy chủ', async () => {
        const calls = fakeServer({ ...base, 'get /api/my/class-sessions': pageOf([]) });
        const user = userEvent.setup();
        renderAt('/my/classes');

        expect(await screen.findByText('Chưa có buổi học nào sắp tới.')).toBeInTheDocument();
        await user.selectOptions(screen.getByLabelText('Lọc theo bộ môn'), 'Zumba');

        await screen.findByText('Chưa có buổi học nào sắp tới.');
        expect(calls.filter((call) => call.key === 'get /api/my/class-sessions').at(-1).params).toMatchObject({ gym_class_id: '2' });
    });

    it('hủy chỗ cần xác nhận; quá hạn hủy thì không có nút và nói rõ hạn', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/my/class-sessions': pageOf([]),
            'get /api/my/class-bookings': pageOf([
                mine(),
                mine({ id: 32, can_cancel: false, session: { ...mine().session, id: 6, gym_class: 'Zumba' } }),
            ]),
            'post /api/my/class-bookings/31/cancel': [200, { data: mine({ status: option('cancelled', 'Đã hủy') }) }],
        });
        const user = userEvent.setup();
        renderAt('/my/classes');

        await user.click(await screen.findByRole('button', { name: 'Chỗ của tôi' }));
        expect(await screen.findByText(/Đã quá hạn hủy/)).toBeInTheDocument();
        expect(screen.getAllByRole('button', { name: /^Hủy chỗ/ })).toHaveLength(1);

        await user.click(screen.getByRole('button', { name: /^Hủy chỗ Yoga/ }));
        expect(posts(calls)).toHaveLength(0);
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Hủy chỗ' }));

        expect(await screen.findByText('Đã hủy chỗ.')).toBeInTheDocument();
        expect(posts(calls)[0].key).toBe('post /api/my/class-bookings/31/cancel');
    });

    it('hiện lỗi khi hủy bị máy chủ từ chối', async () => {
        fakeServer({
            ...base,
            'get /api/my/class-sessions': pageOf([]),
            'get /api/my/class-bookings': pageOf([mine()]),
            'post /api/my/class-bookings/31/cancel': [422, { errors: { booking: ['Chỉ hủy được chỗ trước giờ học ít nhất 2 giờ. Hãy liên hệ quầy lễ tân.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/my/classes');

        await user.click(await screen.findByRole('button', { name: 'Chỗ của tôi' }));
        await user.click(await screen.findByRole('button', { name: /^Hủy chỗ Yoga/ }));
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Hủy chỗ' }));

        expect(await screen.findByText(/Chỉ hủy được chỗ trước giờ học ít nhất 2 giờ/)).toBeInTheDocument();
    });

    it('hội viên không vào được trang quản lý lịch lớp', async () => {
        fakeServer(base);
        renderAt('/admin/class-sessions');

        expect(await screen.findByText(/không có quyền/i)).toBeInTheDocument();
    });
});

describe('Quản lý lớp của Admin', () => {
    const base = {
        'get /api/auth/me': [200, { data: admin }],
        'get /api/meta': metaResponse,
        'get /api/admin/gym-classes/options': [200, { data: [{ id: 1, name: 'Yoga' }] }],
        'get /api/admin/trainers/options': [200, { data: [{ id: 9, name: 'HLV Một', trainer_code: 'PT000009' }] }],
    };

    it('thêm buổi học gửi đúng dữ liệu và làm mới danh sách', async () => {
        let sessions = [];
        const calls = fakeServer({
            ...base,
            'get /api/admin/class-sessions': () => pageOf(sessions),
            'post /api/admin/class-sessions': () => {
                sessions = [session({ booked_count: 0 })];

                return [201, { data: sessions[0] }];
            },
        });
        const user = userEvent.setup();
        renderAt('/admin/class-sessions');

        expect(await screen.findByText('Không có buổi học phù hợp.')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Thêm buổi học' }));
        const dialog = within(await screen.findByRole('dialog'));
        await user.selectOptions(await dialog.findByLabelText('Bộ môn'), 'Yoga');
        await user.selectOptions(dialog.getByLabelText('Huấn luyện viên'), 'PT000009 · HLV Một');
        await user.type(dialog.getByLabelText('Giờ bắt đầu'), '2026-12-12T09:00');
        await user.type(dialog.getByLabelText('Giờ kết thúc'), '2026-12-12T10:00');
        await user.type(dialog.getByLabelText('Phòng (không bắt buộc)'), 'Phòng 1');
        await user.type(dialog.getByLabelText('Sức chứa'), '10');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã thêm buổi Yoga.')).toBeInTheDocument();
        expect(posts(calls)[0].body).toEqual({
            gym_class_id: '1', trainer_id: '9', starts_at: '2026-12-12T09:00', ends_at: '2026-12-12T10:00', room: 'Phòng 1', capacity: '10',
        });
        expect(await screen.findByText('0/10')).toBeInTheDocument();
    });

    it('hiện lỗi trùng lịch ngay tại trường huấn luyện viên', async () => {
        fakeServer({
            ...base,
            'get /api/admin/class-sessions': pageOf([]),
            'post /api/admin/class-sessions': [422, { errors: { trainer_id: ['Huấn luyện viên đã có buổi học khác trùng giờ.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/admin/class-sessions');

        await user.click(await screen.findByRole('button', { name: 'Thêm buổi học' }));
        await user.click(await within(await screen.findByRole('dialog')).findByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Huấn luyện viên đã có buổi học khác trùng giờ.')).toBeInTheDocument();
    });

    it('buổi đã có người đặt khóa giờ, bộ môn, huấn luyện viên; buổi đã hủy không có thao tác sửa', async () => {
        fakeServer({
            ...base,
            'get /api/admin/class-sessions': pageOf([
                session(),
                session({ id: 6, status: cancelledStatus, open: false }),
            ]),
        });
        const user = userEvent.setup();
        renderAt('/admin/class-sessions');

        await screen.findAllByText('Yoga');
        expect(screen.getAllByRole('button', { name: /^Sửa buổi/ })).toHaveLength(1);
        expect(screen.getAllByRole('button', { name: /^Hủy buổi/ })).toHaveLength(1);

        await user.click(screen.getByRole('button', { name: /^Sửa buổi/ }));
        const dialog = within(await screen.findByRole('dialog'));
        expect(dialog.getByText(/chỉ đổi được phòng và sức chứa/)).toBeInTheDocument();
        expect(dialog.getByLabelText('Giờ bắt đầu')).toBeDisabled();
        expect(dialog.getByLabelText('Huấn luyện viên')).toBeDisabled();
        expect(dialog.getByLabelText('Phòng (không bắt buộc)')).toBeEnabled();
        expect(dialog.getByLabelText('Giờ bắt đầu')).toHaveValue('2026-12-12T09:00');
    });

    it('hủy buổi bắt buộc lý do và báo số hội viên bị ảnh hưởng', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/admin/class-sessions': pageOf([session()]),
            'post /api/admin/class-sessions/5/cancel': (config) => (JSON.parse(config.data).reason
                ? [200, { data: session({ status: cancelledStatus, open: false }) }]
                : [422, { errors: { reason: ['Vui lòng nhập lý do.'] } }]),
        });
        const user = userEvent.setup();
        renderAt('/admin/class-sessions');

        await user.click(await screen.findByRole('button', { name: /^Hủy buổi/ }));
        const dialog = within(await screen.findByRole('dialog'));
        expect(dialog.getByText(/3 hội viên đã đặt chỗ sẽ bị hủy chỗ/)).toBeInTheDocument();

        await user.click(dialog.getByRole('button', { name: 'Hủy buổi' }));
        expect(await dialog.findByText('Vui lòng nhập lý do.')).toBeInTheDocument();

        await user.type(dialog.getByLabelText('Lý do'), 'HLV nghỉ ốm');
        await user.click(dialog.getByRole('button', { name: 'Hủy buổi' }));

        expect(await screen.findByText(/Đã hủy buổi học/)).toBeInTheDocument();
        expect(posts(calls).at(-1).body).toEqual({ reason: 'HLV nghỉ ốm' });
    });

    it('xem danh sách đặt chỗ và hủy chỗ của một hội viên', async () => {
        let bookings = [
            { id: 31, status: bookedStatus, booked_at: '2026-12-10T08:00:00+07:00', member: { id: 3, member_code: 'HV000003', name: 'Hội Viên Ba' } },
        ];
        const calls = fakeServer({
            ...base,
            'get /api/admin/class-sessions': pageOf([session()]),
            'get /api/staff/class-sessions/5/bookings': () => [200, { data: bookings }],
            'post /api/admin/class-bookings/31/cancel': () => {
                bookings = [{ ...bookings[0], status: cancelledStatus }];

                return [200, { data: bookings[0] }];
            },
        });
        const user = userEvent.setup();
        renderAt('/admin/class-sessions');

        await user.click(await screen.findByRole('button', { name: /^Đặt chỗ Yoga/ }));
        const dialog = within((await screen.findByRole('heading', { name: 'Danh sách đặt chỗ' })).closest('[role="dialog"]'));
        expect(await dialog.findByText('HV000003')).toBeInTheDocument();

        await user.click(dialog.getByRole('button', { name: 'Hủy chỗ Hội Viên Ba' }));
        const confirm = within((await screen.findByRole('heading', { name: 'Hủy chỗ của hội viên' })).closest('[role="dialog"]'));
        await user.click(confirm.getByRole('button', { name: 'Hủy chỗ' }));

        expect(await screen.findByText('Đã hủy chỗ của Hội Viên Ba.')).toBeInTheDocument();
        expect(posts(calls)[0].key).toBe('post /api/admin/class-bookings/31/cancel');
        expect(screen.queryByRole('button', { name: 'Hủy chỗ Hội Viên Ba' })).not.toBeInTheDocument();
    });

    it('thêm và sửa bộ môn, lỗi trùng tên hiện tại trường', async () => {
        let classes = [{ id: 1, name: 'Yoga', description: null, status: option('active', 'Đang áp dụng', 'success'), sessions_count: 4 }];
        const calls = fakeServer({
            ...base,
            'get /api/admin/gym-classes': () => pageOf(classes),
            'post /api/admin/gym-classes': (config) => {
                const body = JSON.parse(config.data);

                if (body.name === 'Yoga') {
                    return [422, { errors: { name: ['Tên bộ môn đã tồn tại.'] } }];
                }

                classes = [...classes, { id: 2, name: body.name, description: null, status: option('active', 'Đang áp dụng', 'success'), sessions_count: 0 }];

                return [201, { data: classes[1] }];
            },
        });
        const user = userEvent.setup();
        renderAt('/admin/classes');

        expect(await screen.findByText('Yoga')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Thêm bộ môn' }));
        const dialog = within(await screen.findByRole('dialog'));
        await user.type(dialog.getByLabelText('Tên bộ môn'), 'Yoga');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));
        expect(await dialog.findByText('Tên bộ môn đã tồn tại.')).toBeInTheDocument();

        await user.clear(dialog.getByLabelText('Tên bộ môn'));
        await user.type(dialog.getByLabelText('Tên bộ môn'), 'Pilates');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã thêm Pilates.')).toBeInTheDocument();
        expect(posts(calls).at(-1).body).toMatchObject({ name: 'Pilates' });
        expect(await screen.findByText('Pilates')).toBeInTheDocument();
    });
});

describe('Lịch dạy của huấn luyện viên', () => {
    it('chỉ xem danh sách đặt chỗ, không có nút hủy chỗ hay sửa buổi', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: trainerUser }],
            'get /api/trainer/class-sessions': pageOf([session()]),
            'get /api/staff/class-sessions/5/bookings': [200, { data: [
                { id: 31, status: bookedStatus, booked_at: '2026-12-10T08:00:00+07:00', member: { id: 3, member_code: 'HV000003', name: 'Hội Viên Ba' } },
            ] }],
        });
        const user = userEvent.setup();
        renderAt('/trainer/schedule');

        expect(await screen.findByText('12/12/2026 · 09:00–10:00')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /^Sửa/ })).not.toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: /^Danh sách đặt chỗ Yoga/ }));
        const dialog = within(await screen.findByRole('dialog'));

        expect(await dialog.findByText('HV000003')).toBeInTheDocument();
        expect(dialog.queryByRole('button', { name: /^Hủy chỗ/ })).not.toBeInTheDocument();
    });

    it('huấn luyện viên không vào được trang quản lý buổi học của Admin', async () => {
        fakeServer({ 'get /api/auth/me': [200, { data: trainerUser }] });
        renderAt('/admin/class-sessions');

        expect(await screen.findByText(/không có quyền/i)).toBeInTheDocument();
    });
});
