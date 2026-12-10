import { render, screen, waitFor, within } from '@testing-library/react';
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

const gym = option('gym', 'Gym', 'dark');
const pt = option('pt', 'PT', 'primary');
const categories = [gym, pt, option('combo', 'Combo', 'success'), option('class', 'Lớp bộ môn', 'info')];

const trainer = account({ role: option('trainer', 'Huấn luyện viên') });

const record = (overrides = {}) => ({
    id: 31, performed_at: '2026-12-08T09:00:00+07:00', plan_name: 'PT 5 buổi', trainer_name: 'HLV Một',
    note: null, recorded_by: 'Quản trị', voided: null, can_void: false, ...overrides,
});

const sessions = (records, remaining) => pageOf(records, {
    member: { id: 7, name: 'Hội Viên Bảy', member_code: 'HV000007' },
    balance: {
        remaining,
        packages: remaining > 0 ? [{ id: 9, plan_name: 'PT 5 buổi', total: 5, used: 5 - remaining, remaining, end_date: '2027-01-21' }] : [],
    },
});

const posts = (calls) => calls.filter((call) => call.key.startsWith('post'));

afterEach(restoreServer);

describe('Danh mục gói theo loại', () => {
    const base = {
        'get /api/auth/me': [200, { data: account() }],
        'get /api/meta': [200, { ...meta, plan_categories: categories, catalog_statuses: [] }],
        'get /api/admin/membership-plans': pageOf([]),
        'get /api/admin/gym-classes/options': [200, { data: [{ id: 2, name: 'Yoga cơ bản' }] }],
        'post /api/admin/membership-plans': [201, { data: { id: 8, name: 'Yoga 1 tháng' } }],
    };

    it('form chỉ hỏi trường đúng loại và không gửi trường của loại khác', async () => {
        const calls = fakeServer(base);
        const user = userEvent.setup();
        renderAt('/admin/plans');

        await user.click(await screen.findByRole('button', { name: 'Thêm gói tập' }));
        const dialog = within(screen.getByRole('dialog'));
        expect(dialog.queryByLabelText('Số buổi PT')).not.toBeInTheDocument();
        expect(dialog.queryByLabelText('Bộ môn')).not.toBeInTheDocument();

        await user.selectOptions(dialog.getByLabelText('Loại gói'), 'pt');
        await user.type(dialog.getByLabelText('Số buổi PT'), '10');
        await user.selectOptions(dialog.getByLabelText('Loại gói'), 'class');
        expect(dialog.queryByLabelText('Số buổi PT')).not.toBeInTheDocument();
        await user.selectOptions(await dialog.findByLabelText('Bộ môn'), await dialog.findByRole('option', { name: 'Yoga cơ bản' }));
        await user.type(dialog.getByLabelText('Tên gói'), 'Yoga 1 tháng');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã thêm Yoga 1 tháng.')).toBeInTheDocument();
        expect(posts(calls)[0].body).toMatchObject({ category: 'class', gym_class_id: '2', pt_sessions: '' });
    });
});

describe('Buổi PT', () => {
    it('Admin trừ một buổi rồi hoàn lại kèm lý do', async () => {
        let records = [];
        const calls = fakeServer({
            'get /api/auth/me': [200, { data: account() }],
            'get /api/meta': [200, { ...meta, genders: [] }],
            'get /api/admin/trainers/options': [200, { data: [] }],
            'get /api/admin/members/7': [200, { data: {
                id: 7, user_id: 70, member_code: 'HV000007', name: 'Hội Viên Bảy', email: 'bay@fitcore.test', phone: null,
                status: option('active', 'Đang hoạt động'), gender: null, date_of_birth: null, address: null,
                emergency_contact: null, joined_at: '2026-12-01', trainer: null, assignments: [],
            } }],
            'get /api/admin/members/7/pt-sessions': () => sessions(records, records.some((item) => !item.voided) ? 4 : 5),
            'post /api/admin/members/7/pt-sessions': () => {
                records = [record({ can_void: true })];

                return [201, { data: records[0] }];
            },
            'post /api/admin/pt-sessions/31/void': () => {
                records = [record({ voided: { at: '2026-12-08T10:00:00+07:00', by: 'Quản trị', reason: 'Ghi nhầm' } })];

                return [200, { data: records[0] }];
            },
        });
        const user = userEvent.setup();
        renderAt('/admin/members/7');

        await user.click(await screen.findByRole('button', { name: 'Ghi nhận buổi tập' }));
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Trừ một buổi' }));
        expect(await screen.findByText('Đã trừ một buổi PT.')).toBeInTheDocument();
        await waitFor(() => expect(screen.getByTestId('pt-remaining')).toHaveTextContent('4 buổi'));
        expect(posts(calls)[0].body.idempotency_key).toHaveLength(32);

        await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
        await user.click(await screen.findByRole('button', { name: 'Hoàn buổi' }));
        const dialog = within(screen.getByRole('dialog'));
        await user.type(dialog.getByLabelText('Lý do hoàn buổi'), 'Ghi nhầm');
        await user.click(dialog.getByRole('button', { name: 'Hoàn buổi' }));

        expect(await screen.findByText('Đã hoàn lại một buổi PT.')).toBeInTheDocument();
        expect(await screen.findByText('Đã hoàn lại')).toBeInTheDocument();
        expect(posts(calls)[1].body).toEqual({ reason: 'Ghi nhầm' });
    });

    it('huấn luyện viên ghi buổi cho hội viên được phân công, không có nút hoàn buổi', async () => {
        const calls = fakeServer({
            'get /api/auth/me': [200, { data: trainer }],
            'get /api/trainer/members': pageOf([{ id: 7, member_code: 'HV000007', name: 'Hội Viên Bảy', phone: null, pt_remaining: 4 }]),
            'get /api/staff/members/7': [200, { data: { id: 7, member_code: 'HV000007', name: 'Hội Viên Bảy', active: true, trainer_name: 'HLV Một' } }],
            'get /api/trainer/members/7/pt-sessions': sessions([record()], 4),
            'post /api/trainer/members/7/pt-sessions': [422, { errors: { member: ['Hội viên không còn buổi PT.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/trainer/members');

        await user.click(await screen.findByRole('link', { name: 'Buổi PT HV000007' }));
        expect(await screen.findByText('Hội Viên Bảy (HV000007)')).toBeInTheDocument();
        expect(await screen.findByText('Buổi tập PT')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Hoàn buổi' })).not.toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Ghi nhận buổi tập' }));
        const dialog = within(screen.getByRole('dialog'));
        await user.click(dialog.getByRole('button', { name: 'Trừ một buổi' }));

        expect(await dialog.findByText('Hội viên không còn buổi PT.')).toBeInTheDocument();
        expect(posts(calls)).toHaveLength(1);
    });

    it('hội viên không vào được trang của huấn luyện viên', async () => {
        const calls = fakeServer({ 'get /api/auth/me': [200, { data: account({ role: memberRole }) }] });
        renderAt('/trainer/members');

        expect(await screen.findByText(/không có quyền/i)).toBeInTheDocument();
        expect(calls.some((call) => call.key.includes('/api/trainer'))).toBe(false);
    });

    it('hội viên thấy gói theo loại và số buổi còn lại, không tự trừ được', async () => {
        const plan = (id, name, category, ptSessions) => ({ id, name, category, pt_sessions: ptSessions, duration_days: 45, price: '1500000.00', benefits: null });
        fakeServer({
            'get /api/auth/me': [200, { data: account({ role: memberRole }) }],
            'get /api/my/subscriptions': pageOf([], { summary: { active: [], suspended: null, pending: null, next_type: 'new' } }),
            'get /api/my/payments': pageOf([]),
            'get /api/my/plans': [200, { data: [plan(1, 'Gym 1 tháng', gym, null), plan(2, 'PT 5 buổi', pt, 5)], methods: { online: [], bank_transfer: null } }],
            'get /api/my/pt-sessions': sessions([], 5),
        });
        renderAt('/my/membership');

        const group = await screen.findByRole('region', { name: 'Gói PT' });
        expect(within(group).getByText('45 ngày · 5 buổi PT')).toBeInTheDocument();
        expect(within(group).queryByText('Gym 1 tháng')).not.toBeInTheDocument();
        expect(await screen.findByTestId('pt-remaining')).toHaveTextContent('5 buổi');
        expect(screen.queryByRole('button', { name: 'Ghi nhận buổi tập' })).not.toBeInTheDocument();
    });
});
