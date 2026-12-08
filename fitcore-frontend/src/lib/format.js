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
