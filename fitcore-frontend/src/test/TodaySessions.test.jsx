import { render, screen, within } from '@testing-library/react';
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
const trainerUser = account({ id: 2, role: option('trainer', 'Huấn luyện viên') });
const memberUser = account({ id: 3, role: memberRole });

// Mốc rất xa trong quá khứ hoặc tương lai để giai đoạn không phụ thuộc đồng hồ máy chạy test.
const session = (id, name, startYear, endYear, overrides = {}) => ({
    id,
    gym_class: { id, name },
    trainer: { id: 9, name: 'HLV Một' },
    starts_at: `${startYear}-01-01T09:00:00+07:00`,
    ends_at: `${endYear}-01-01T10:00:00+07:00`,
    room: 'Phòng 1',
    capacity: 10,
    booked_count: 3,
    status: option('scheduled', 'Đã lên lịch', 'success'),
    open: false,
    ...overrides,
});

const today = (sessions) => [200, { data: sessions, date: '2026-12-16' }];
const panel = () => screen.findByRole('region', { name: 'Buổi tập hôm nay' });

afterEach(restoreServer);

describe('Buổi tập hôm nay', () => {
    it('nêu rõ từng buổi đang ở giai đoạn nào', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: trainerUser }],
            'get /api/class-sessions/today': today([
                session(1, 'Yoga', 2000, 2000),
                session(2, 'Zumba', 2000, 2100),
                session(3, 'Boxing', 2100, 2100),
                session(4, 'Pilates', 2100, 2100, { status: option('cancelled', 'Đã hủy') }),
            ]),
        });
        renderAt('/');

        const region = await panel();
        expect(await within(region).findByText('Đang diễn ra')).toBeInTheDocument();
        expect(within(region).getByText('Buổi tập hôm nay · 16/12/2026')).toBeInTheDocument();
        expect(within(region).getByText('Đã kết thúc')).toBeInTheDocument();
        expect(within(region).getByText('Sắp diễn ra')).toBeInTheDocument();
        expect(within(region).getByText('Đã hủy')).toBeInTheDocument();
        expect(within(region).getAllByRole('button', { name: /Danh sách đặt chỗ hôm nay/ })).toHaveLength(4);
    });

    it('báo cho hội viên khi hôm nay chưa đặt buổi nào', async () => {
        fakeServer({
            'get /api/auth/me': [200, { data: memberUser }],
            'get /api/class-sessions/today': today([]),
        });
        renderAt('/');

        const region = await panel();
        expect(await within(region).findByText('Hôm nay bạn chưa đặt chỗ buổi học nào.')).toBeInTheDocument();
    });
});
