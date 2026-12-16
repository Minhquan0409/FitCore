import { render, screen, waitFor, within } from '@testing-library/react';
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

const option = (value, label, color = 'secondary') => ({ value, label, color });
const pageOf = (records, extra = {}) => [200, { data: records, meta: { current_page: 1, last_page: 1, total: records.length }, ...extra }];

const trainer = account({ id: 2, name: 'HLV Một', role: option('trainer', 'Huấn luyện viên') });
const admin = account();

const memberInfo = (overrides = {}) => [200, { data: { id: 7, member_code: 'HV000007', name: 'Hội Viên Bảy', active: true, trainer_name: 'HLV Một', ...overrides } }];

const draft = option('draft', 'Bản nháp', 'warning');
const active = option('active', 'Đang áp dụng', 'success');
const archived = option('archived', 'Đã lưu trữ');

const squat = { id: 1, name: 'Squat', muscle_group: 'Chân' };

const workoutPlan = (overrides = {}) => ({
    id: 11, title: 'Tăng cơ 8 tuần', goal: 'Tăng cơ', start_date: '2026-12-01', end_date: null,
    status: draft, next_statuses: [active, archived], editable: true, trainer_name: 'HLV Một', created_by: 'HLV Một',
    items: [{ id: 21, exercise: squat, day_no: 1, sets: 4, reps: 10, duration_seconds: null, note: null, completed_at: null }],
    completed_count: 0,
    ...overrides,
});

const posts = (calls, verb = 'post') => calls.filter((call) => call.key.startsWith(verb));

afterEach(restoreServer);

describe('Dashboard huấn luyện viên', () => {
    it('hiển thị số liệu thật từ API và dẫn tới hội viên cần chú ý', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: trainer }],
            'get /api/trainer/dashboard': [200, { data: {
                members: 8, without_workout_plan: 3, without_nutrition_plan: 5, stale_progress: 2, stale_progress_days: 30,
                pt_sessions_this_month: 12,
                pt_sessions_by_month: [{ month: '2026-11', count: 4 }, { month: '2026-12', count: 12 }],
                attention: [{ id: 7, member_code: 'HV000007', name: 'Hội Viên Bảy', reasons: ['Chưa có kế hoạch tập đang áp dụng'] }],
            } }],
        });
        renderAt('/');

        expect(await screen.findByText('Hội viên phụ trách')).toBeInTheDocument();
        expect(screen.getByText('Quá 30 ngày chưa có số đo')).toBeInTheDocument();
        expect(screen.getByText('12')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Hội Viên Bảy' })).toHaveAttribute('href', '/trainer/members/7');
        expect(screen.getByText('Chưa có kế hoạch tập đang áp dụng')).toBeInTheDocument();
    });
});

describe('Kế hoạch tập luyện', () => {
    const base = {
        'get /api/auth/me': [200, { data: trainer }],
        'get /api/staff/members/7': memberInfo(),
        'get /api/staff/exercises/options': [200, { data: [{ ...squat, status: active }, { id: 2, name: 'Plank', muscle_group: null, status: active }] }],
    };

    it('huấn luyện viên tạo kế hoạch và gửi đúng dữ liệu', async () => {
        let plans = [];
        const calls = fakeServer({
            ...base,
            'get /api/staff/members/7/workout-plans': () => pageOf(plans),
            'post /api/staff/members/7/workout-plans': () => {
                plans = [workoutPlan()];

                return [201, { data: plans[0] }];
            },
        });
        const user = userEvent.setup();
        renderAt('/trainer/members/7');

        expect(await screen.findByText('Hội viên chưa có kế hoạch tập luyện nào.')).toBeInTheDocument();
        await user.click(screen.getByRole('button', { name: 'Tạo kế hoạch tập luyện' }));
        const dialog = within(await screen.findByRole('dialog'));
        await user.type(dialog.getByLabelText('Tên kế hoạch'), 'Tăng cơ 8 tuần');
        await user.selectOptions(await dialog.findByLabelText('Bài tập 1'), 'Squat');
        await user.type(dialog.getByLabelText('Số hiệp 1'), '4');
        await user.type(dialog.getByLabelText('Số lần 1'), '10');
        await user.click(dialog.getByRole('button', { name: 'Thêm bài tập' }));
        expect(dialog.getByLabelText('Bài tập 2')).toBeInTheDocument();
        await user.click(dialog.getByRole('button', { name: 'Xóa bài tập 2' }));
        expect(dialog.queryByLabelText('Bài tập 2')).not.toBeInTheDocument();
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã tạo "Tăng cơ 8 tuần" ở trạng thái bản nháp.')).toBeInTheDocument();
        expect(posts(calls)[0].body).toMatchObject({
            title: 'Tăng cơ 8 tuần',
            items: [{ exercise_id: '1', day_no: '1', sets: '4', reps: '10' }],
        });
        expect(await screen.findByText('4 hiệp × 10 lần')).toBeInTheDocument();
    });

    it('hiện lỗi máy chủ ngay tại dòng và trường tương ứng', async () => {
        fakeServer({
            ...base,
            'get /api/staff/members/7/workout-plans': pageOf([]),
            'post /api/staff/members/7/workout-plans': [422, { errors: { 'items.0.sets': ['Nhập số hiệp và số lần, hoặc thời lượng.'], items: ['Có bài tập đã ngừng áp dụng.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/trainer/members/7');

        await user.click(await screen.findByRole('button', { name: 'Tạo kế hoạch tập luyện' }));
        const dialog = within(await screen.findByRole('dialog'));
        await user.click(await dialog.findByRole('button', { name: 'Lưu' }));

        expect(await dialog.findByText('Nhập số hiệp và số lần, hoặc thời lượng.')).toBeInTheDocument();
        expect(dialog.getByText('Có bài tập đã ngừng áp dụng.')).toBeInTheDocument();
    });

    it('chỉ hiện thao tác theo trạng thái; áp dụng cần xác nhận và hiện lỗi từ máy chủ', async () => {
        const calls = fakeServer({
            ...base,
            'get /api/staff/members/7/workout-plans': pageOf([
                workoutPlan(),
                workoutPlan({ id: 12, title: 'Kế hoạch cũ', status: archived, next_statuses: [], editable: false }),
            ]),
            'patch /api/staff/workout-plans/11/status': [422, { errors: { status: ['Hội viên đang có kế hoạch đang áp dụng. Hãy lưu trữ kế hoạch đó trước.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/trainer/members/7');

        const old = within(await screen.findByRole('region', { name: 'Kế hoạch cũ' }));
        expect(old.queryByRole('button')).not.toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Áp dụng Tăng cơ 8 tuần' }));
        expect(posts(calls, 'patch')).toHaveLength(0);
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Áp dụng' }));

        expect(await screen.findByText('Hội viên đang có kế hoạch đang áp dụng. Hãy lưu trữ kế hoạch đó trước.')).toBeInTheDocument();
        expect(posts(calls, 'patch')[0].body).toEqual({ status: 'active' });
    });

    it('hội viên đã ngừng hoạt động không có nút tạo mới', async () => {
        fakeServer({ ...base, 'get /api/staff/members/7': memberInfo({ active: false }), 'get /api/staff/members/7/workout-plans': pageOf([]) });
        renderAt('/trainer/members/7');

        expect(await screen.findByText(/đã ngừng hoạt động, chỉ xem được/)).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Tạo kế hoạch tập luyện' })).not.toBeInTheDocument();
    });

    it('huấn luyện viên không phụ trách nhận lỗi 403 từ máy chủ', async () => {
        fakeServer({ ...base, 'get /api/staff/members/7': [403, {}] });
        renderAt('/trainer/members/7');

        expect(await screen.findByText('Bạn không có quyền thực hiện thao tác này.')).toBeInTheDocument();
    });
});

describe('Hội viên xem bài tập', () => {
    const member = account({ id: 9, role: option('member', 'Hội viên') });
    const plan = { ...workoutPlan({ status: active }), next_statuses: undefined, editable: undefined, created_by: undefined };

    it('thấy bài tập trong kế hoạch của mình, không có thao tác quản lý', async () => {
        const calls = fakeServer({ 'get /api/auth/me': [200, { data: member }], 'get /api/my/workout-plans': pageOf([plan]) });
        const user = userEvent.setup();
        renderAt('/');

        await user.click(await screen.findByRole('link', { name: 'Kế hoạch tập luyện' }));
        const region = within(await screen.findByRole('region', { name: 'Tăng cơ 8 tuần' }));
        expect(region.getByText('Squat')).toBeInTheDocument();
        expect(region.getByText('4 hiệp × 10 lần')).toBeInTheDocument();
        expect(region.queryByRole('button')).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Tạo kế hoạch/ })).not.toBeInTheDocument();
        expect(screen.queryByText(/Lập bởi/)).not.toBeInTheDocument();
        expect(calls.some((call) => call.key.includes('/api/staff'))).toBe(false);
    });

    it('hiện trạng thái trống khi chưa được giao kế hoạch', async () => {
        fakeServer({ 'get /api/auth/me': [200, { data: member }], 'get /api/my/workout-plans': pageOf([]) });
        renderAt('/my/workout');

        expect(await screen.findByText('Hội viên chưa có kế hoạch tập luyện nào.')).toBeInTheDocument();
    });

    it('huấn luyện viên không vào được trang của hội viên', async () => {
        const calls = fakeServer({ 'get /api/auth/me': [200, { data: trainer }] });
        renderAt('/my/workout');

        expect(await screen.findByText(/không có quyền/i)).toBeInTheDocument();
        expect(calls.some((call) => call.key.includes('/api/my'))).toBe(false);
    });
});

describe('Khu vực hội viên', () => {
    const member = account({ id: 9, role: option('member', 'Hội viên') });
    const sub = { id: 1, plan_name: 'PT 10 buổi', category: option('pt', 'PT', 'primary'), end_date: '2027-01-05', days_left: 25, pt_remaining: 8 };

    it('Dashboard hiển thị số liệu thật từ API', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: member }],
            'get /api/my/dashboard': [200, { data: {
                trainer_name: 'HLV Một', subscriptions: [sub], has_pending_order: true, has_suspended: false,
                attendance: { this_month: 7, last_check_in: '2026-12-09T09:00:00+07:00', by_month: [{ month: '2026-12', count: 7 }] },
                workout: { id: 3, title: 'Tăng cơ', total: 6, completed: 2 }, nutrition: { id: 4, title: 'Thực đơn giảm mỡ', calories: 1800 },
                progress: { count: 3, last_recorded_on: '2026-12-08', latest_weight_kg: 76.5, weight_change_kg: -3.5 },
            } }],
        });
        renderAt('/');

        expect(await screen.findByText('25 ngày')).toBeInTheDocument();
        expect(screen.getByText('2/6')).toBeInTheDocument();
        expect(screen.getByText('76.5 kg')).toBeInTheDocument();
        expect(screen.getByText('-3.5 kg so với lần đầu')).toBeInTheDocument();
        expect(screen.getByText('7')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Xử lý đơn' })).toHaveAttribute('href', '/my/membership');
        expect(screen.getByRole('link', { name: 'Thực đơn giảm mỡ' })).toHaveAttribute('href', '/my/nutrition');
    });

    it('Dashboard của hội viên mới hiện trạng thái trống, không có số liệu giả', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: member }],
            'get /api/my/dashboard': [200, { data: {
                trainer_name: null, subscriptions: [], has_pending_order: false, has_suspended: false,
                attendance: { this_month: 0, last_check_in: null, by_month: [] }, workout: null, nutrition: null,
                progress: { count: 0, last_recorded_on: null, latest_weight_kg: null, weight_change_kg: null },
            } }],
        });
        renderAt('/');

        expect(await screen.findByText('Chưa có')).toBeInTheDocument();
        expect(screen.getByText('Chưa có lượt tập nào')).toBeInTheDocument();
        expect(screen.getByText('Chưa có thực đơn đang áp dụng.')).toBeInTheDocument();
    });

    it('đánh dấu và bỏ dấu bài đã tập, hiện lỗi từ máy chủ', async () => {
        let done = null;
        const plan = () => ({ ...workoutPlan({ status: active }), next_statuses: undefined, editable: undefined, created_by: undefined, completed_count: done ? 1 : 0, items: [{ ...workoutPlan().items[0], completed_at: done }] });
        const calls = fakeServer({
            'get /api/auth/me': [200, { data: member }],
            'get /api/my/workout-plans': () => pageOf([plan()]),
            'patch /api/my/workout-items/21/completion': (config) => {
                done = JSON.parse(config.data).completed ? '2026-12-09T09:00:00+07:00' : null;

                return [200, { data: plan() }];
            },
        });
        const user = userEvent.setup();
        renderAt('/my/workout');

        const box = await screen.findByRole('checkbox', { name: 'Đã tập Squat' });
        expect(box).not.toBeChecked();
        await user.click(box);
        expect(await screen.findByText('Đã hoàn thành 1/1 bài')).toBeInTheDocument();
        expect(screen.getByRole('checkbox', { name: 'Đã tập Squat' })).toBeChecked();

        await user.click(screen.getByRole('checkbox', { name: 'Đã tập Squat' }));
        expect(await screen.findByText('Đã hoàn thành 0/1 bài')).toBeInTheDocument();
        expect(calls.filter((call) => call.key.startsWith('patch')).map((call) => call.body)).toEqual([{ completed: true }, { completed: false }]);
    });

    it('kế hoạch đã lưu trữ chỉ xem, không có ô đánh dấu', async () => {
        const archivedPlan = { ...workoutPlan({ status: archived }), next_statuses: undefined, editable: undefined, created_by: undefined };
        fakeServer({ 'get /api/auth/me': [200, { data: member }], 'get /api/my/workout-plans': pageOf([archivedPlan]) });
        renderAt('/my/workout');

        expect(await screen.findByText('Squat')).toBeInTheDocument();
        expect(screen.queryByRole('checkbox')).not.toBeInTheDocument();
    });

    it('hiện lỗi khi máy chủ từ chối đánh dấu', async () => {
        const plan = { ...workoutPlan({ status: active }), next_statuses: undefined, editable: undefined, created_by: undefined };
        fakeServer({
            'get /api/auth/me': [200, { data: member }],
            'get /api/my/workout-plans': pageOf([plan]),
            'patch /api/my/workout-items/21/completion': [422, { errors: { completed: ['Chỉ đánh dấu được bài tập của kế hoạch đang áp dụng.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/my/workout');

        await user.click(await screen.findByRole('checkbox', { name: 'Đã tập Squat' }));
        expect(await screen.findByText('Chỉ đánh dấu được bài tập của kế hoạch đang áp dụng.')).toBeInTheDocument();
    });

    it('xem thực đơn được giao', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: member }],
            'get /api/my/nutrition-plans': pageOf([{
                id: 31, title: 'Thực đơn giảm mỡ', goal: null, start_date: '2026-12-01', end_date: null, status: active, trainer_name: 'HLV Một',
                meals: [{ id: 1, name: 'Bữa sáng', meal_time: '07:30', foods: 'Yến mạch', calories: 450, protein_g: '25.5', carb_g: '50.0', fat_g: '12.0' }],
                totals: { calories: 450, protein_g: 25.5, carb_g: 50, fat_g: 12 },
            }]),
        });
        renderAt('/my/nutrition');

        const region = within(await screen.findByRole('region', { name: 'Thực đơn giảm mỡ' }));
        expect(region.getByText('Yến mạch')).toBeInTheDocument();
        expect(region.queryByRole('button')).not.toBeInTheDocument();
    });

    it('tự ghi số đo; không có nút sửa, xóa và cột người ghi', async () => {
        let current = { data: [], summary: { count: 0, first_weight_kg: null, latest_weight_kg: null, weight_change_kg: null } };
        const calls = fakeServer({
            'get /api/auth/me': [200, { data: member }],
            'get /api/my/progress': () => pageOf(current.data, { chart: current.data, summary: current.summary }),
            'post /api/my/progress': () => {
                const record = { id: 1, recorded_on: '2026-12-09', weight_kg: 70.5, height_cm: null, body_fat_pct: null, muscle_mass_kg: null, chest_cm: null, waist_cm: null, hip_cm: null, training_result: null, note: null, edited: false };
                current = { data: [record], summary: { count: 1, first_weight_kg: 70.5, latest_weight_kg: 70.5, weight_change_kg: 0 } };

                return [201, { data: record }];
            },
        });
        const user = userEvent.setup();
        renderAt('/my/progress');

        await user.click(await screen.findByRole('button', { name: 'Ghi số đo mới' }));
        const dialog = within(await screen.findByRole('dialog'));
        await user.type(dialog.getByLabelText('Cân nặng (kg)'), '70.5');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã ghi nhận số đo mới.')).toBeInTheDocument();
        expect(posts(calls)[0].body).toMatchObject({ weight_kg: '70.5' });
        expect(await screen.findByTestId('progress-count')).toHaveTextContent('1');
        expect(screen.queryByRole('button', { name: /Sửa số đo/ })).not.toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Xóa số đo/ })).not.toBeInTheDocument();
        expect(screen.queryByRole('columnheader', { name: 'Người ghi' })).not.toBeInTheDocument();
    });

    it('huấn luyện viên không vào được các trang của hội viên', async () => {
        const calls = fakeServer({ 'get /api/auth/me': [200, { data: trainer }] });
        renderAt('/my/progress');

        expect(await screen.findByText(/không có quyền/i)).toBeInTheDocument();
        expect(calls.some((call) => call.key.includes('/api/my'))).toBe(false);
    });
});

describe('Kế hoạch dinh dưỡng', () => {
    it('hiện bữa ăn và tổng dinh dưỡng từ máy chủ', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: trainer }],
            'get /api/staff/members/7': memberInfo(),
            'get /api/staff/members/7/workout-plans': pageOf([]),
            'get /api/staff/members/7/nutrition-plans': pageOf([{
                id: 31, title: 'Thực đơn giảm mỡ', goal: null, start_date: '2026-12-01', end_date: '2027-01-01', status: active,
                next_statuses: [archived], editable: true, trainer_name: 'HLV Một', created_by: 'HLV Một',
                meals: [{ id: 1, name: 'Bữa sáng', meal_time: '07:30', foods: 'Yến mạch, trứng', calories: 450, protein_g: '25.5', carb_g: '50.0', fat_g: '12.0' }],
                totals: { calories: 450, protein_g: 25.5, carb_g: 50, fat_g: 12 },
            }]),
        });
        const user = userEvent.setup();
        renderAt('/trainer/members/7?tab=nutrition');

        expect(await screen.findByText('Yến mạch, trứng')).toBeInTheDocument();
        expect(screen.getByText('07:30')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Lưu trữ Thực đơn giảm mỡ' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Sửa Thực đơn giảm mỡ' })).toBeInTheDocument();
        await user.click(screen.getByRole('tab', { name: 'Tập luyện' }));
        expect(await screen.findByText('Hội viên chưa có kế hoạch tập luyện nào.')).toBeInTheDocument();
    });
});

describe('Tiến độ', () => {
    const progress = (records, summary) => pageOf(records, {
        chart: records.map((record) => ({ ...record })).reverse(),
        summary,
    });

    const record = (overrides = {}) => ({
        id: 1, recorded_on: '2026-12-08', weight_kg: 77.5, height_cm: null, body_fat_pct: null, muscle_mass_kg: null,
        chest_cm: null, waist_cm: 80, hip_cm: null, training_result: 'Squat 80kg x 5', note: null, recorded_by: 'HLV Một', ...overrides,
    });

    it('ghi số đo mới và hiện lịch sử, thay đổi cân nặng', async () => {
        let current = progress([], { count: 0, first_weight_kg: null, latest_weight_kg: null, weight_change_kg: null });
        const calls = fakeServer({
            'get /api/auth/me': [200, { data: trainer }],
            'get /api/staff/members/7': memberInfo(),
            'get /api/staff/members/7/progress': () => current,
            'post /api/staff/members/7/progress': () => {
                current = progress([record()], { count: 1, first_weight_kg: 80, latest_weight_kg: 77.5, weight_change_kg: -2.5 });

                return [201, { data: record() }];
            },
        });
        const user = userEvent.setup();
        renderAt('/trainer/members/7?tab=progress');

        expect(await screen.findByText('Chưa có số đo nào.')).toBeInTheDocument();
        expect(screen.getByTestId('weight-change')).toHaveTextContent('—');

        await user.click(screen.getByRole('button', { name: 'Ghi số đo mới' }));
        const dialog = within(await screen.findByRole('dialog'));
        await user.type(dialog.getByLabelText('Cân nặng (kg)'), '77.5');
        await user.type(dialog.getByLabelText('Vòng eo (cm)'), '80');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã ghi nhận số đo mới.')).toBeInTheDocument();
        expect(posts(calls)[0].body).toMatchObject({ weight_kg: '77.5', waist_cm: '80', height_cm: '' });
        expect(await screen.findByText('Squat 80kg x 5')).toBeInTheDocument();
        expect(screen.getByTestId('weight-change')).toHaveTextContent('-2.5 kg');
        expect(screen.getByTestId('progress-count')).toHaveTextContent('1');
    });

    it('hiện lỗi số đo không hợp lệ tại trường', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: trainer }],
            'get /api/staff/members/7': memberInfo(),
            'get /api/staff/members/7/progress': progress([], { count: 0, first_weight_kg: null, latest_weight_kg: null, weight_change_kg: null }),
            'post /api/staff/members/7/progress': [422, { errors: { weight_kg: ['Cân nặng phải nằm trong khoảng từ 20 đến 400.'] } }],
        });
        const user = userEvent.setup();
        renderAt('/trainer/members/7?tab=progress');

        await user.click(await screen.findByRole('button', { name: 'Ghi số đo mới' }));
        const dialog = within(await screen.findByRole('dialog'));
        await user.type(dialog.getByLabelText('Cân nặng (kg)'), '5');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await dialog.findByText('Cân nặng phải nằm trong khoảng từ 20 đến 400.')).toBeInTheDocument();
    });
});

describe('Sửa và xóa số đo', () => {
    const record = (overrides = {}) => ({
        id: 5, recorded_on: '2026-12-08', weight_kg: 77.5, height_cm: null, body_fat_pct: null, muscle_mass_kg: null,
        chest_cm: null, waist_cm: null, hip_cm: null, training_result: null, note: null, recorded_by: 'HLV Một', edited: false, ...overrides,
    });
    const page = (records) => pageOf(records, { chart: records, summary: { count: records.length, first_weight_kg: 77.5, latest_weight_kg: 77.5, weight_change_kg: 0 } });

    it('sửa số đo gửi PUT với giá trị đã có và hiện lỗi từ máy chủ', async () => {
        const calls = fakeServer({
            'get /api/auth/me': [200, { data: trainer }],
            'get /api/staff/members/7': memberInfo(),
            'get /api/staff/members/7/progress': page([record()]),
            'put /api/staff/progress/5': (config) => (JSON.parse(config.data).weight_kg === '5'
                ? [422, { errors: { weight_kg: ['Cân nặng phải nằm trong khoảng từ 20 đến 400.'] } }]
                : [200, { data: record({ weight_kg: 76, edited: true }) }]),
        });
        const user = userEvent.setup();
        renderAt('/trainer/members/7?tab=progress');

        await user.click(await screen.findByRole('button', { name: 'Sửa số đo 08/12/2026' }));
        const dialog = within(await screen.findByRole('dialog'));
        const weight = dialog.getByLabelText('Cân nặng (kg)');
        expect(weight).toHaveValue(77.5);
        await user.clear(weight);
        await user.type(weight, '5');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));
        expect(await dialog.findByText('Cân nặng phải nằm trong khoảng từ 20 đến 400.')).toBeInTheDocument();

        await user.clear(weight);
        await user.type(weight, '76');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã cập nhật số đo.')).toBeInTheDocument();
        expect(posts(calls, 'put').at(-1).body).toMatchObject({ weight_kg: '76', recorded_on: '2026-12-08', waist_cm: '' });
    });

    it('xóa số đo cần xác nhận', async () => {
        let records = [record()];
        const calls = fakeServer({
            'get /api/auth/me': [200, { data: trainer }],
            'get /api/staff/members/7': memberInfo(),
            'get /api/staff/members/7/progress': () => page(records),
            'delete /api/staff/progress/5': () => {
                records = [];

                return [204, {}];
            },
        });
        const user = userEvent.setup();
        renderAt('/trainer/members/7?tab=progress');

        await user.click(await screen.findByRole('button', { name: 'Xóa số đo 08/12/2026' }));
        expect(posts(calls, 'delete')).toHaveLength(0);
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Xóa số đo' }));

        expect(await screen.findByText('Đã xóa số đo ngày 08/12/2026.')).toBeInTheDocument();
        expect(await screen.findByText('Chưa có số đo nào.')).toBeInTheDocument();
        expect(posts(calls, 'delete')).toHaveLength(1);
    });
});

describe('Thư viện bài tập', () => {
    const exercises = [{ id: 1, name: 'Squat', muscle_group: 'Chân', description: null, status: active }];
    const base = {
        'get /api/meta': [200, { catalog_statuses: [active, option('inactive', 'Ngừng áp dụng')] }],
        'get /api/staff/exercises': pageOf(exercises),
    };

    it('huấn luyện viên thêm và sửa được bài tập', async () => {
        const calls = fakeServer({ ...base, 'get /api/auth/me': [200, { data: trainer }], 'post /api/staff/exercises': [201, { data: exercises[0] }] });
        const user = userEvent.setup();
        renderAt('/exercises');

        expect(await screen.findByText('Squat')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Sửa Squat' })).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Thêm bài tập' }));
        await user.type(within(screen.getByRole('dialog')).getByLabelText('Tên bài tập'), 'Deadlift');
        await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã thêm Squat.')).toBeInTheDocument();
        expect(posts(calls)[0].body).toMatchObject({ name: 'Deadlift' });
    });

    it('Admin sửa và ngừng áp dụng bài tập', async () => {
        const calls = fakeServer({ ...base, 'get /api/auth/me': [200, { data: admin }], 'put /api/staff/exercises/1': [200, { data: { ...exercises[0], name: 'Back Squat' } }] });
        const user = userEvent.setup();
        renderAt('/exercises');

        await user.click(await screen.findByRole('button', { name: 'Sửa Squat' }));
        const dialog = within(screen.getByRole('dialog'));
        await user.selectOptions(dialog.getByLabelText('Trạng thái'), 'inactive');
        await user.click(dialog.getByRole('button', { name: 'Lưu' }));

        expect(await screen.findByText('Đã cập nhật Back Squat.')).toBeInTheDocument();
        expect(posts(calls, 'put')[0].body).toMatchObject({ name: 'Squat', status: 'inactive' });
    });

    it('xem được hướng dẫn cách tập của bài có hướng dẫn', async () => {
        fakeServer({
            ...base,
            'get /api/auth/me': [200, { data: trainer }],
            'get /api/staff/exercises': pageOf([
                { ...exercises[0], instructions: 'Đẩy hông ra sau rồi gập gối.' },
                { ...exercises[0], id: 2, name: 'Plank', instructions: null },
            ]),
        });
        const user = userEvent.setup();
        renderAt('/exercises');

        await user.click(await screen.findByRole('button', { name: 'Cách tập Squat' }));

        expect(within(screen.getByRole('dialog')).getByText('Đẩy hông ra sau rồi gập gối.')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Cách tập Plank', hidden: true })).not.toBeInTheDocument();
    });

    it('phát video YouTube nhúng cho bài chỉ có video và gỡ trình phát khi đóng', async () => {
        fakeServer({
            ...base,
            'get /api/auth/me': [200, { data: trainer }],
            'get /api/staff/exercises': pageOf([
                { ...exercises[0], instructions: null, video_url: 'https://www.youtube.com/watch?v=abcDEF_-123', video_id: 'abcDEF_-123' },
            ]),
        });
        const user = userEvent.setup();
        renderAt('/exercises');

        await user.click(await screen.findByRole('button', { name: 'Cách tập Squat' }));

        const dialog = screen.getByRole('dialog');
        expect(within(dialog).getByTitle('Video hướng dẫn Squat')).toHaveAttribute('src', 'https://www.youtube-nocookie.com/embed/abcDEF_-123');
        expect(within(dialog).getByRole('link', { name: 'Mở trên YouTube' })).toHaveAttribute('href', 'https://www.youtube.com/watch?v=abcDEF_-123');

        await user.click(within(dialog).getByText('Đóng', { selector: '.modal-footer button' }));
        await waitFor(() => expect(screen.queryByTitle('Video hướng dẫn Squat')).not.toBeInTheDocument());
    });

    it('hội viên không vào được thư viện', async () => {
        const calls = fakeServer({ ...base, 'get /api/auth/me': [200, { data: account({ role: option('member', 'Hội viên') }) }] });
        renderAt('/exercises');

        expect(await screen.findByText(/không có quyền/i)).toBeInTheDocument();
        expect(calls.some((call) => call.key.includes('/api/staff'))).toBe(false);
    });
});
