import { render, screen, waitFor, within } from '@testing-library/react';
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

const admin = account();
const memberUser = account({ id: 3, name: 'Hội Viên Ba', role: memberRole });
const trainerUser = account({ id: 2, name: 'HLV Một', role: { value: 'trainer', label: 'Huấn luyện viên', color: 'secondary' } });

const message = (overrides = {}) => ({
    id: 1, body: 'Phòng tập mở cửa lúc mấy giờ?', from_member: true, mine: false,
    sender: 'Hội Viên Ba', created_at: '2026-12-30T08:00:00+07:00', ...overrides,
});

const thread = (messages, extra = {}) => (config) => [200, {
    data: config.params?.after === undefined ? messages : messages.filter((item) => item.id > config.params.after),
    has_more: false,
    max_length: 2000,
    ...extra,
}];

const inbox = [200, {
    data: [{
        member: { id: 7, name: 'Hội Viên Ba', member_code: 'HV000007' },
        last_message: { body: 'Cho mình hỏi giá gói', from_member: true },
        unread_count: 2,
        last_message_at: '2026-12-30T08:00:00+07:00',
    }],
    meta: { current_page: 1, last_page: 1, total: 1 },
}];

const sent = (calls, key) => calls.filter((call) => call.key === key);

afterEach(restoreServer);

describe('Chat hỗ trợ phía hội viên', () => {
    const reply = message({ id: 2, body: 'Từ 5 giờ sáng bạn nhé.', from_member: false, sender: 'Quản trị A' });

    const handlers = (overrides = {}) => ({
        'get /api/auth/me': [200, { data: memberUser }],
        'get /api/my/messages/unread-count': [200, { unread_count: 1 }],
        'get /api/my/messages': thread([message({ mine: true }), reply]),
        'post /api/my/messages/read': [204, null],
        ...overrides,
    });

    it('hiện số chưa đọc, nội dung hội thoại và đánh dấu đã đọc đến tin của phòng tập', async () => {
        const calls = fakeServer(handlers());
        renderAt('/my/messages');

        expect(await screen.findByText('Từ 5 giờ sáng bạn nhé.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Tin nhắn, 1 chưa đọc' })).toHaveAttribute('href', '/my/messages');
        await waitFor(() => expect(sent(calls, 'post /api/my/messages/read')[0]?.body).toEqual({ up_to: 2 }));
    });

    it('gửi tin, xóa ô nhập rồi tải tin mới sau mốc đã đọc từ máy chủ', async () => {
        const calls = fakeServer(handlers({
            'post /api/my/messages': [201, { data: message({ id: 3, body: 'Cảm ơn ạ', mine: true }) }],
        }));
        const user = userEvent.setup();
        renderAt('/my/messages');

        const box = await screen.findByRole('textbox', { name: 'Tin nhắn' });
        await user.type(box, 'Cảm ơn ạ{Enter}');

        expect(await screen.findByText('Cảm ơn ạ')).toBeInTheDocument();
        expect(box).toHaveValue('');
        expect(sent(calls, 'post /api/my/messages')[0].body).toMatchObject({ body: 'Cảm ơn ạ' });
        // Mốc hỏi tin mới không nhảy theo tin vừa gửi.
        await waitFor(() => expect(sent(calls, 'get /api/my/messages').at(-1).params).toEqual({ after: 2 }));
    });

    it('gửi lỗi thì giữ nội dung và gửi lại cùng mã tin', async () => {
        let attempts = 0;
        const calls = fakeServer(handlers({
            'post /api/my/messages': () => (++attempts === 1 ? [500, {}] : [201, { data: message({ id: 3, body: 'Alo', mine: true }) }]),
        }));
        const user = userEvent.setup();
        renderAt('/my/messages');

        const box = await screen.findByRole('textbox', { name: 'Tin nhắn' });
        await user.type(box, 'Alo');
        await user.click(screen.getByRole('button', { name: 'Gửi' }));

        expect(await screen.findByRole('alert')).toHaveTextContent('Không kết nối được máy chủ');
        expect(box).toHaveValue('Alo');

        await user.click(screen.getByRole('button', { name: 'Gửi' }));
        await waitFor(() => expect(box).toHaveValue(''));

        const [first, second] = sent(calls, 'post /api/my/messages');
        expect(second.body.client_id).toBe(first.body.client_id);
    });
});

describe('Hộp thư của Admin', () => {
    const handlers = (memberExtra = {}) => ({
        'get /api/auth/me': [200, { data: admin }],
        'get /api/admin/conversations/unread-count': [200, { unread_count: 2 }],
        'get /api/admin/conversations': inbox,
        'get /api/admin/members/7/messages': thread([message()], {
            member: { id: 7, name: 'Hội Viên Ba', member_code: 'HV000007', active: true, ...memberExtra },
        }),
        'post /api/admin/members/7/messages/read': [204, null],
        'post /api/admin/members/7/messages': [201, { data: message({ id: 2, body: 'Chào bạn', from_member: false, mine: true }) }],
    });

    it('mở hội thoại từ danh sách và trả lời', async () => {
        const calls = fakeServer(handlers());
        const user = userEvent.setup();
        renderAt('/admin/messages');

        await user.click(await screen.findByRole('link', { name: /Cho mình hỏi giá gói/ }));
        const log = await screen.findByRole('log', { name: 'Nội dung trò chuyện' });
        expect(within(log).getByText('Phòng tập mở cửa lúc mấy giờ?')).toBeInTheDocument();

        await user.type(screen.getByRole('textbox', { name: 'Tin nhắn' }), 'Chào bạn');
        await user.click(screen.getByRole('button', { name: 'Gửi' }));

        expect(await within(log).findByText('Chào bạn')).toBeInTheDocument();
        expect(sent(calls, 'post /api/admin/members/7/messages')).toHaveLength(1);
    });

    it('không cho nhắn hội viên đã ngừng hoạt động', async () => {
        fakeServer(handlers({ active: false }));
        renderAt('/admin/messages/7');

        expect(await screen.findByText(/đã ngừng hoạt động nên không thể nhắn thêm/)).toBeInTheDocument();
        expect(screen.queryByRole('textbox', { name: 'Tin nhắn' })).not.toBeInTheDocument();
    });
});

describe('Huấn luyện viên', () => {
    it('không có nút Tin nhắn và không gọi API chat', async () => {
        const calls = fakeServer({ 'get /api/auth/me': [200, { data: trainerUser }] });
        renderAt('/profile');

        expect(await screen.findByRole('button', { name: 'Thông báo' })).toBeInTheDocument();
        expect(screen.queryByRole('link', { name: /Tin nhắn/ })).not.toBeInTheDocument();
        expect(calls.some((call) => call.key.includes('messages') || call.key.includes('conversations'))).toBe(false);
    });
});
