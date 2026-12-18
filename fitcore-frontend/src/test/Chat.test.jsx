import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it } from 'vitest';
import App from '../App';
import { account, fakeServer, memberRole, restoreServer } from './fakeServer';

const renderAt = (path = '/profile') => render(
    <MemoryRouter initialEntries={[path]}>
        <App />
    </MemoryRouter>,
);

const memberUser = account({ id: 3, name: 'Hội Viên Ba', role: memberRole });
const adminUser = account();

const status = (overrides = {}) => ({ enabled: true, consented: true, consented_at: '2026-12-10T08:00:00+07:00', max_question_length: 500, ...overrides });
const actions = [
    { key: 'membership', label: 'Gói tập của tôi còn bao lâu?' },
    { key: 'classes', label: 'Lớp học sắp tới' },
];

const chatServer = (overrides = {}, state = {}) => fakeServer({
    'get /api/auth/me': [200, { data: memberUser }],
    'get /api/my/chat/status': [200, { data: status(state) }],
    'get /api/my/chat/quick-actions': [200, { data: actions }],
    'get /api/my/chat/history': [200, { data: [] }],
    ...overrides,
});

const openChat = async (user) => {
    await user.click(await screen.findByRole('button', { name: 'Mở trợ lý FitCore' }));

    return screen.findByRole('dialog', { name: 'Trợ lý FitCore' });
};

afterEach(restoreServer);

describe('Trợ lý chat của hội viên', () => {
    it('chỉ hiện cho hội viên và chưa gọi API cho tới khi mở khung', async () => {
        const calls = chatServer();
        renderAt();

        expect(await screen.findByRole('button', { name: 'Mở trợ lý FitCore' })).toBeInTheDocument();
        expect(calls.filter((call) => call.key.includes('/chat/'))).toHaveLength(0);
    });

    it('không hiện cho quản trị viên', async () => {
        fakeServer({ 'get /api/auth/me': [200, { data: adminUser }] });
        renderAt('/profile');

        await screen.findByRole('heading', { name: 'Hồ sơ cá nhân', level: 1 });
        expect(screen.queryByRole('button', { name: 'Mở trợ lý FitCore' })).not.toBeInTheDocument();
    });

    it('trả lời câu hỏi nhanh bằng chữ thuần và thẻ lớp học có liên kết tới trang lớp', async () => {
        const user = userEvent.setup();
        const calls = chatServer({
            'post /api/my/chat/quick': [200, {
                data: {
                    key: 'classes',
                    question: 'Lớp học sắp tới',
                    reply: 'Các buổi học sắp tới:\n• <b>Yoga</b>',
                    cards: [
                        { type: 'class_session', id: 5, title: 'Yoga', weekday: 'Thứ Bảy', date: '2026-12-12', start_time: '09:00', end_time: '10:00', room: 'Phòng 1', trainer: 'HLV Một', seats_left: 7, can_book: false, unavailable_reason: 'Bạn chưa có gói Lớp học' },
                        { type: 'ban_ve_la_hoac_loi', title: 'Bị bỏ qua' },
                    ],
                },
            }],
        });
        renderAt();
        const dialog = await openChat(user);

        await user.click(await within(dialog).findByRole('button', { name: 'Lớp học sắp tới' }));

        expect(await within(dialog).findByText(/Các buổi học sắp tới/)).toBeInTheDocument();
        // HTML trong câu trả lời hiện nguyên văn như chữ, không thành thẻ.
        expect(within(dialog).getByText(/<b>Yoga<\/b>/)).toBeInTheDocument();
        expect(dialog.querySelector('b')).toBeNull();
        expect(within(dialog).getByText('Thứ Bảy 12/12/2026 · 09:00–10:00 · Phòng 1')).toBeInTheDocument();
        expect(within(dialog).getByText('Chưa đặt được: Bạn chưa có gói Lớp học')).toBeInTheDocument();
        expect(within(dialog).getByRole('link', { name: 'Mở lịch lớp để đặt chỗ' })).toHaveAttribute('href', '/my/classes');
        expect(within(dialog).queryByText('Bị bỏ qua')).not.toBeInTheDocument();
        expect(calls.find((call) => call.key === 'post /api/my/chat/quick').body).toEqual({ key: 'classes' });
    });

    it('khi AI chưa bật chỉ còn câu hỏi nhanh, không có ô nhập', async () => {
        const user = userEvent.setup();
        chatServer({}, { enabled: false, consented: false });
        renderAt();
        const dialog = await openChat(user);

        expect(await within(dialog).findByText(/chưa được bật/)).toBeInTheDocument();
        expect(within(dialog).getByRole('button', { name: 'Lớp học sắp tới' })).toBeInTheDocument();
        expect(within(dialog).queryByLabelText('Câu hỏi cho trợ lý')).not.toBeInTheDocument();
    });

    it('xin đồng ý trước khi cho hỏi tự do, rồi mới hiện ô nhập', async () => {
        const user = userEvent.setup();
        const calls = chatServer({
            'put /api/my/chat/consent': [200, { data: { consented: true, consented_at: '2026-12-10T08:00:00+07:00' } }],
        }, { consented: false, consented_at: null });
        renderAt();
        const dialog = await openChat(user);

        expect(await within(dialog).findByText(/Họ tên, email, số điện thoại/)).toBeInTheDocument();
        expect(within(dialog).queryByLabelText('Câu hỏi cho trợ lý')).not.toBeInTheDocument();

        await user.click(within(dialog).getByRole('button', { name: 'Đồng ý và dùng trợ lý AI' }));

        expect(await within(dialog).findByLabelText('Câu hỏi cho trợ lý')).toBeInTheDocument();
        expect(calls.some((call) => call.key === 'put /api/my/chat/consent')).toBe(true);
        expect(within(dialog).queryByText(/Họ tên, email, số điện thoại/)).not.toBeInTheDocument();
    });

    it('nạp lịch sử, gửi câu hỏi bằng Enter và hiện câu trả lời kèm thẻ bài tập an toàn', async () => {
        const user = userEvent.setup();
        const calls = chatServer({
            'get /api/my/chat/history': [200, { data: [{ id: 1, question: 'Câu cũ', reply: 'Trả lời cũ', created_at: '2026-12-09T08:00:00+07:00' }] }],
            'post /api/my/chat/messages': [200, {
                data: {
                    id: 2,
                    reply: 'Hạ hông xuống rồi đứng lên.',
                    cards: [
                        { type: 'exercise', title: 'Squat', muscle_group: 'Chân', video_url: 'https://www.youtube.com/watch?v=abcDEF_-123' },
                        { type: 'exercise', title: 'Plank', muscle_group: 'Bụng', video_url: 'javascript:alert(1)' },
                    ],
                },
            }],
        });
        renderAt();
        const dialog = await openChat(user);

        expect(await within(dialog).findByText('Trả lời cũ')).toBeInTheDocument();

        const input = within(dialog).getByLabelText('Câu hỏi cho trợ lý');
        await user.type(input, 'Squat tập thế nào?');
        await user.keyboard('{Shift>}{Enter}{/Shift}');
        expect(calls.some((call) => call.key === 'post /api/my/chat/messages')).toBe(false);

        await user.keyboard('{Enter}');

        expect(await within(dialog).findByText('Hạ hông xuống rồi đứng lên.')).toBeInTheDocument();
        expect(calls.find((call) => call.key === 'post /api/my/chat/messages').body).toEqual({ message: 'Squat tập thế nào?\n'.trim() });
        expect(input).toHaveValue('');
        expect(within(dialog).getByRole('link', { name: 'Xem video hướng dẫn' })).toHaveAttribute('href', 'https://www.youtube.com/watch?v=abcDEF_-123');
        expect(within(dialog).getByRole('link', { name: 'Xem video hướng dẫn' })).toHaveAttribute('rel', 'noopener noreferrer');
        // Liên kết lạ (javascript:) không được biến thành link.
        expect(within(dialog).getAllByRole('link', { name: 'Xem video hướng dẫn' })).toHaveLength(1);
        expect(within(dialog).getByText('Plank')).toBeInTheDocument();
    });

    it('không gửi câu hỏi trống', async () => {
        const user = userEvent.setup();
        const calls = chatServer();
        renderAt();
        const dialog = await openChat(user);

        await within(dialog).findByLabelText('Câu hỏi cho trợ lý');
        expect(within(dialog).getByRole('button', { name: 'Gửi câu hỏi' })).toBeDisabled();

        await user.type(within(dialog).getByLabelText('Câu hỏi cho trợ lý'), '   ');
        expect(within(dialog).getByRole('button', { name: 'Gửi câu hỏi' })).toBeDisabled();
        expect(calls.some((call) => call.key === 'post /api/my/chat/messages')).toBe(false);
    });

    it('hiện thông điệp của máy chủ khi hết hạn mức hoặc AI lỗi, và vẫn cho dùng nút hỏi nhanh', async () => {
        const user = userEvent.setup();
        chatServer({
            'post /api/my/chat/messages': [429, { message: 'Bạn đã hỏi quá nhiều trong một phút. Hãy thử lại sau hoặc dùng các nút hỏi nhanh.', code: 'member_limit' }],
        });
        renderAt();
        const dialog = await openChat(user);

        await user.type(await within(dialog).findByLabelText('Câu hỏi cho trợ lý'), 'Xin chào{Enter}');

        expect(await within(dialog).findByRole('alert')).toHaveTextContent('Bạn đã hỏi quá nhiều trong một phút');
        expect(within(dialog).getByRole('button', { name: 'Lớp học sắp tới' })).toBeEnabled();
        expect(within(dialog).getByLabelText('Câu hỏi cho trợ lý')).toBeEnabled();
    });

    it('quay về hộp xin đồng ý khi máy chủ báo chưa đồng ý', async () => {
        const user = userEvent.setup();
        chatServer({
            'post /api/my/chat/messages': [403, { message: 'Bạn cần đồng ý chia sẻ dữ liệu tập luyện với dịch vụ AI trước khi dùng trợ lý.', code: 'consent_required' }],
        });
        renderAt();
        const dialog = await openChat(user);

        await user.type(await within(dialog).findByLabelText('Câu hỏi cho trợ lý'), 'Xin chào{Enter}');

        expect(await within(dialog).findByRole('button', { name: 'Đồng ý và dùng trợ lý AI' })).toBeInTheDocument();
        expect(within(dialog).queryByLabelText('Câu hỏi cho trợ lý')).not.toBeInTheDocument();
    });

    it('báo lỗi chung khi không kết nối được', async () => {
        const user = userEvent.setup();
        chatServer({ 'post /api/my/chat/quick': [500, {}] });
        renderAt();
        const dialog = await openChat(user);

        await user.click(await within(dialog).findByRole('button', { name: 'Lớp học sắp tới' }));

        expect(await within(dialog).findByRole('alert')).toHaveTextContent('Không kết nối được máy chủ');
    });

    it('rút lại đồng ý sau khi xác nhận: xóa tin nhắn và hỏi đồng ý lại', async () => {
        const user = userEvent.setup();
        const calls = chatServer({
            'get /api/my/chat/history': [200, { data: [{ id: 1, question: 'Câu cũ', reply: 'Trả lời cũ', created_at: '2026-12-09T08:00:00+07:00' }] }],
            'delete /api/my/chat/consent': [200, { data: { consented: false, consented_at: null } }],
        });
        renderAt();
        const dialog = await openChat(user);

        expect(await within(dialog).findByText('Trả lời cũ')).toBeInTheDocument();
        await user.click(within(dialog).getByRole('button', { name: 'Rút lại đồng ý' }));

        const confirm = (await screen.findByText(/toàn bộ lịch sử trò chuyện đã lưu sẽ bị xóa/)).closest('.modal-content');
        expect(calls.some((call) => call.key === 'delete /api/my/chat/consent')).toBe(false);
        await user.click(within(confirm).getByRole('button', { name: 'Rút lại đồng ý' }));

        expect(await within(dialog).findByRole('button', { name: 'Đồng ý và dùng trợ lý AI' })).toBeInTheDocument();
        expect(within(dialog).queryByText('Trả lời cũ')).not.toBeInTheDocument();
        expect(calls.some((call) => call.key === 'delete /api/my/chat/consent')).toBe(true);
    });

    it('báo lỗi và cho thử lại khi không tải được trợ lý', async () => {
        const user = userEvent.setup();
        chatServer({ 'get /api/my/chat/status': [500, {}] });
        renderAt();
        const dialog = await openChat(user);

        expect(await within(dialog).findByText('Không tải được trợ lý.')).toBeInTheDocument();
        expect(within(dialog).getByRole('button', { name: 'Thử lại' })).toBeInTheDocument();
    });

    it('đóng bằng nút đóng hoặc phím Escape và giữ nguyên tin nhắn khi mở lại', async () => {
        const user = userEvent.setup();
        chatServer({ 'post /api/my/chat/quick': [200, { data: { key: 'membership', question: 'x', reply: 'Còn 29 ngày.', cards: [] } }] });
        renderAt();
        let dialog = await openChat(user);

        await user.click(await within(dialog).findByRole('button', { name: 'Gói tập của tôi còn bao lâu?' }));
        expect(await within(dialog).findByText('Còn 29 ngày.')).toBeInTheDocument();

        await user.click(within(dialog).getByRole('button', { name: 'Đóng trợ lý' }));
        expect(screen.queryByRole('dialog', { name: 'Trợ lý FitCore' })).not.toBeInTheDocument();

        dialog = await openChat(user);
        expect(within(dialog).getByText('Còn 29 ngày.')).toBeInTheDocument();

        await user.keyboard('{Escape}');
        expect(screen.queryByRole('dialog', { name: 'Trợ lý FitCore' })).not.toBeInTheDocument();
    });
});
