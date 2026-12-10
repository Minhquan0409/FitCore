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
const admin = account();
const trainerUser = account({ id: 2, name: 'HLV Một', role: option('trainer', 'Huấn luyện viên') });
const memberUser = account({ id: 3, name: 'Hội Viên Ba', role: memberRole });

const notification = (overrides = {}) => ({
    id: 'n1', kind: 'class.booked', title: 'Đặt chỗ thành công', body: 'Bạn đã đặt chỗ Yoga lúc 09:00 ngày 12/12/2026.',
    link: '/my/classes', sender: null, read: false, created_at: '2026-12-10T08:00:00+07:00', ...overrides,
});

const inbox = (items, unread = items.filter((item) => !item.read).length) => [200, {
    data: items, meta: { current_page: 1, last_page: 1, total: items.length }, unread_count: unread,
}];

const posts = (calls, verb = 'post') => calls.filter((call) => call.key.startsWith(verb));

afterEach(restoreServer);

describe('Chuông thông báo', () => {
    it('hiện số chưa đọc lấy từ máy chủ', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: memberUser }],
            'get /api/my/dashboard': [404, {}],
            'get /api/notifications/unread-count': [200, { unread_count: 3 }],
        });
        renderAt('/profile');

        expect(await screen.findByRole('button', { name: 'Thông báo, 3 chưa đọc' })).toBeInTheDocument();
    });

    it('mở chuông, bấm thông báo thì đánh dấu đã đọc và chuyển tới trang liên quan', async () => {
        const calls = fakeServer({
            'get /api/auth/me': [200, { data: memberUser }],
            'get /api/notifications/unread-count': [200, { unread_count: 1 }],
            'get /api/notifications': inbox([notification()]),
            'post /api/notifications/n1/read': [200, { data: notification({ read: true }) }],
            'get /api/my/class-sessions': [200, { data: [], meta: { current_page: 1, last_page: 1, total: 0 } }],
            'get /api/meta': [200, { gym_classes: [] }],
        });
        const user = userEvent.setup();
        renderAt('/profile');

        await user.click(await screen.findByRole('button', { name: 'Thông báo, 1 chưa đọc' }));
        await user.click(await screen.findByText('Đặt chỗ thành công'));

        expect(posts(calls)[0].key).toBe('post /api/notifications/n1/read');
        expect(await screen.findByText('Chưa có buổi học nào sắp tới.')).toBeInTheDocument();
    });

    it('hiện lỗi trong chuông khi tải thông báo thất bại và cho thử lại', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: memberUser }],
            'get /api/notifications/unread-count': [200, { unread_count: 0 }],
            'get /api/notifications': [500, {}],
        });
        const user = userEvent.setup();
        renderAt('/profile');

        await user.click(await screen.findByRole('button', { name: 'Thông báo' }));

        expect(await screen.findByText('Không kết nối được máy chủ, vui lòng thử lại.')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Thử lại' })).toBeInTheDocument();
    });
});

describe('Trang Thông báo', () => {
    const base = { 'get /api/auth/me': [200, { data: memberUser }] };

    it('liệt kê, đánh dấu từng thông báo và tất cả là đã đọc', async () => {
        let items = [notification(), notification({ id: 'n2', title: 'Gói tập đã hết hạn', kind: 'membership.expired', link: '/my/membership' })];
        const calls = fakeServer({
            ...base,
            'get /api/notifications': () => inbox(items),
            'post /api/notifications/n1/read': () => {
                items = items.map((item) => (item.id === 'n1' ? { ...item, read: true } : item));

                return [200, { data: items[0] }];
            },
            'post /api/notifications/read-all': () => {
                items = items.map((item) => ({ ...item, read: true }));

                return [200, { unread_count: 0 }];
            },
        });
        const user = userEvent.setup();
        renderAt('/notifications');

        expect(await screen.findByText('Gói tập đã hết hạn')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Chưa đọc (2)' })).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Đánh dấu đã đọc: Đặt chỗ thành công' }));
        expect(await screen.findByRole('button', { name: 'Chưa đọc (1)' })).toBeInTheDocument();
        expect(posts(calls)[0].key).toBe('post /api/notifications/n1/read');

        await user.click(screen.getByRole('button', { name: 'Đánh dấu tất cả đã đọc' }));
        expect(await screen.findByRole('button', { name: 'Chưa đọc (0)' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Đánh dấu tất cả đã đọc' })).toBeDisabled();
    });

    it('tab Chưa đọc lọc ở máy chủ và báo khi đã đọc hết', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/notifications': (config) => (config.params?.unread ? inbox([], 0) : inbox([notification({ read: true })], 0)),
        });
        const user = userEvent.setup();
        renderAt('/notifications');

        expect(await screen.findByText('Đặt chỗ thành công')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: /^Chưa đọc/ }));

        expect(await screen.findByText('Bạn đã đọc hết thông báo.')).toBeInTheDocument();
        expect(calls.filter((call) => call.key === 'get /api/notifications').at(-1).params).toMatchObject({ unread: '1' });
    });

    it('thông báo trống và thông báo do người dùng gửi hiện tên người gửi', async () => {
        fakeServer({
            ...base,
            'get /api/notifications': inbox([notification({ kind: 'announcement', title: 'Nghỉ lễ', body: 'Nghỉ ngày 25/12.', link: '/notifications', sender: 'Quản trị FitCore' })]),
        });
        renderAt('/notifications');

        expect(await screen.findByText(/Từ Quản trị FitCore/)).toBeInTheDocument();
        // Thông báo tự soạn không có nút "Xem" dẫn về chính trang này.
        expect(screen.queryByRole('link', { name: /Xem chi tiết/ })).not.toBeInTheDocument();
    });

    it('hiện trạng thái trống', async () => {
        fakeServer({ ...base, 'get /api/notifications': inbox([]) });
        renderAt('/notifications');

        expect(await screen.findByText('Bạn chưa có thông báo nào.')).toBeInTheDocument();
    });
});

describe('Gửi thông báo', () => {
    it('Admin chọn nhóm, gửi và thấy số người nhận; lỗi trường hiện tại chỗ', async () => {
        const calls = fakeServer({
            'get /api/auth/me': [200, { data: admin }],
            'post /api/announcements': (config) => (JSON.parse(config.data).title
                ? [201, { recipients: 12 }]
                : [422, { errors: { title: ['Vui lòng nhập tiêu đề.'] } }]),
        });
        const user = userEvent.setup();
        renderAt('/announcements');

        await user.click(await screen.findByRole('button', { name: 'Gửi thông báo' }));
        expect(await screen.findByText('Vui lòng nhập tiêu đề.')).toBeInTheDocument();

        expect(screen.queryByLabelText('Chọn từng hội viên')).not.toBeInTheDocument();
        await user.selectOptions(screen.getByLabelText('Gửi tới'), 'Tất cả hội viên đang hoạt động');
        await user.type(screen.getByLabelText('Tiêu đề'), 'Nghỉ lễ');
        await user.type(screen.getByLabelText('Nội dung'), 'Nghỉ ngày 25/12.');
        await user.click(screen.getByRole('button', { name: 'Gửi thông báo' }));

        expect(await screen.findByText('Đã gửi thông báo cho 12 người.')).toBeInTheDocument();
        expect(posts(calls).at(-1).body).toEqual({ audience: 'members', title: 'Nghỉ lễ', body: 'Nghỉ ngày 25/12.' });
        expect(screen.getByLabelText('Tiêu đề')).toHaveValue('');
    });

    it('Admin không có lựa chọn của huấn luyện viên và không gọi API danh sách hội viên', async () => {
        const calls = fakeServer({ 'get /api/auth/me': [200, { data: admin }] });
        renderAt('/announcements');

        const audience = await screen.findByLabelText('Gửi tới');
        expect(within(audience).queryByRole('option', { name: 'Chọn từng hội viên' })).not.toBeInTheDocument();
        expect(calls.some((call) => call.key.includes('members/options'))).toBe(false);
    });

    it('huấn luyện viên chọn từng hội viên và chỉ gửi các ID đã chọn', async () => {
        const calls = fakeServer({
            'get /api/auth/me': [200, { data: trainerUser }],
            'get /api/trainer/members/options': [200, { data: [
                { id: 7, member_code: 'HV000007', name: 'Hội Viên Bảy' },
                { id: 8, member_code: 'HV000008', name: 'Hội Viên Tám' },
            ] }],
            'post /api/announcements': [201, { recipients: 1 }],
        });
        const user = userEvent.setup();
        renderAt('/announcements');

        await user.selectOptions(await screen.findByLabelText('Gửi tới'), 'Chọn từng hội viên');
        await user.click(await screen.findByLabelText('HV000008 · Hội Viên Tám'));
        await user.type(screen.getByLabelText('Tiêu đề'), 'Nhắc lịch tập');
        await user.type(screen.getByLabelText('Nội dung'), 'Mai 6h sáng.');
        await user.click(screen.getByRole('button', { name: 'Gửi thông báo' }));

        expect(await screen.findByText('Đã gửi thông báo cho 1 người.')).toBeInTheDocument();
        expect(posts(calls).at(-1).body).toEqual({ audience: 'selected', member_ids: [8], title: 'Nhắc lịch tập', body: 'Mai 6h sáng.' });
    });

    it('huấn luyện viên chưa chọn ai thì thấy lỗi từ máy chủ tại danh sách hội viên', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: trainerUser }],
            'get /api/trainer/members/options': [200, { data: [{ id: 7, member_code: 'HV000007', name: 'Hội Viên Bảy' }] }],
            'post /api/announcements': [422, { errors: { member_ids: ['Vui lòng chọn hội viên.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/announcements');

        await user.selectOptions(await screen.findByLabelText('Gửi tới'), 'Chọn từng hội viên');
        await screen.findByLabelText('HV000007 · Hội Viên Bảy');
        await user.click(screen.getByRole('button', { name: 'Gửi thông báo' }));

        expect(await screen.findByText('Vui lòng chọn hội viên.')).toBeInTheDocument();
    });

    it('hội viên không vào được trang gửi thông báo', async () => {
        fakeServer({ 'get /api/auth/me': [200, { data: memberUser }] });
        renderAt('/announcements');

        expect(await screen.findByText(/không có quyền/i)).toBeInTheDocument();
    });
});
