const money = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 2 });
const dateTime = new Intl.DateTimeFormat('vi-VN', {
    day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Ho_Chi_Minh',
});

export const formatMoney = (value) => money.format(Number(value));

/** "2026-12-07" → "07/12/2026"; không đi qua Date để tránh lệch múi giờ. */
export const formatDate = (value) => (value ? value.split('-').reverse().join('/') : '—');

export const formatPeriod = (start, end) => (start ? `${formatDate(start)} – ${formatDate(end)}` : '—');

export const formatDateTime =(value) => (value ? dateTime.format(new Date(value)) : '—');

/** 95 → "1 giờ 35 phút"; chưa có giờ ra thì "—". */
export const formatDuration = (minutes) => {
    if (minutes === null || minutes === undefined) {
        return '—';
    }

    const hours = Math.floor(minutes / 60);

    return hours ? `${hours} giờ ${minutes % 60} phút` : `${minutes} phút`;
};

/** Nội dung của một gói bán: "30 ngày · 5 buổi PT". */
export const formatPlanContents = (plan) => [
    `${plan.duration_days} ngày`,
    plan.pt_sessions ? `${plan.pt_sessions} buổi PT` : null,
].filter(Boolean).join(' · ');

/** 90 → "1 phút 30 giây"; 60 → "1 phút"; 45 → "45 giây". */
export const formatSeconds = (seconds) => {
    const minutes = Math.floor(seconds / 60);
    const rest = seconds % 60;

    return [minutes ? `${minutes} phút` : null, rest || !minutes ? `${rest} giây` : null].filter(Boolean).join(' ');
};

const time = new Intl.DateTimeFormat('vi-VN', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Ho_Chi_Minh' });

/** Hai mốc ISO → "09:00–10:00". */
export const formatTimeRange = (start, end) => `${time.format(new Date(start))}–${time.format(new Date(end))}`;

/** Buổi học → "12/12/2026 · 09:00–10:00". API trả giờ theo múi giờ ứng dụng nên cắt phần ngày từ chuỗi ISO. */
export const formatSessionTime = (start, end) => `${formatDate(start.slice(0, 10))} · ${formatTimeRange(start, end)}`;

const isoDay = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Ho_Chi_Minh' });

/** Hôm nay theo giờ Việt Nam, dạng Y-m-d cho ô lọc ngày. */
export const todayIso = () => isoDay.format(new Date());

/** Thời điểm ISO có rơi vào ngày hôm nay (giờ Việt Nam) hay không. */
export const isToday = (value) => value.slice(0, 10) === todayIso();

/** ISO "2026-12-12T09:00:00+07:00" → "2026-12-12T09:00" cho ô datetime-local. */
export const toDateTimeInput = (value) => value.slice(0, 16);

/** Nhóm báo cáo: "2026-12-05" → "05/12"; "2026-12" → "12/2026". */
export const formatBucket = (bucket) => (bucket.length === 10 ? `${bucket.slice(8)}/${bucket.slice(5, 7)}` : bucket.split('-').reverse().join('/'));

const percent = new Intl.NumberFormat('vi-VN');

/** 62.5 → "62,5%"; chưa có dữ liệu thì "—". */
export const formatPercent = (value) => (value === null || value === undefined ? '—' : `${percent.format(value)}%`);
