import { useState } from 'react';
import { Button, Form, Nav } from 'react-bootstrap';
import FilterSelect from '../../components/FilterSelect';
import { ErrorState, LoadingState } from '../../components/States';
import useFetch from '../../hooks/useFetch';
import { formatDate } from '../../lib/format';
import AttendanceReport from './reports/AttendanceReport';
import ClassReport from './reports/ClassReport';
import MemberReport from './reports/MemberReport';
import RetentionReport from './reports/RetentionReport';
import RevenueReport from './reports/RevenueReport';
import TrainerReport from './reports/TrainerReport';

const tabs = [
    { key: 'revenue', label: 'Doanh thu', Report: RevenueReport, grouped: true },
    { key: 'members', label: 'Hội viên', Report: MemberReport },
    { key: 'retention', label: 'Giữ chân', Report: RetentionReport, rangeLabel: 'Gói hết hạn' },
    { key: 'attendance', label: 'Điểm danh', Report: AttendanceReport, grouped: true },
    { key: 'trainers', label: 'Huấn luyện viên', Report: TrainerReport },
    { key: 'classes', label: 'Lớp học', Report: ClassReport },
];

const groups = [{ value: 'day', label: 'Theo ngày' }, { value: 'month', label: 'Theo tháng' }];

/** Tải và hiện một báo cáo. */
function ReportView({ tab, params }) {
    const report = useFetch(`/api/admin/reports/${tab.key}`, params);

    if (report.error) {
        return <ErrorState message={Object.values(report.fields)[0] ?? report.error} onRetry={report.reload} />;
    }

    if (!report.data) {
        return <LoadingState />;
    }

    const { range, data } = report.data;

    return (
        <>
            <p className="text-secondary small" data-testid="report-range">
                {tab.rangeLabel ?? 'Số liệu'} từ {formatDate(range.from)} đến {formatDate(range.to)}.
            </p>
            <tab.Report data={data} />
        </>
    );
}

/** Báo cáo tổng hợp từ database; mọi khoảng ngày được máy chủ kiểm tra lại. */
export default function Reports() {
    const [tab, setTab] = useState(tabs[0]);
    const [draft, setDraft] = useState({ from: '', to: '', group: '' });
    const [applied, setApplied] = useState({});
    const params = Object.fromEntries(Object.entries(applied).filter(([key, value]) => value && (key !== 'group' || tab.grouped)));
    const change = (field) => (value) => setDraft((current) => ({ ...current, [field]: value }));

    const apply = (event) => {
        event.preventDefault();
        setApplied(draft);
    };

    return (
        <>
            <Nav variant="pills" className="gap-1 mb-3 flex-wrap">
                {tabs.map((item) => (
                    <Nav.Link key={item.key} as="button" type="button" active={item.key === tab.key} onClick={() => setTab(item)}>
                        {item.label}
                    </Nav.Link>
                ))}
            </Nav>

            <Form onSubmit={apply} className="row g-2 align-items-end mb-4" aria-label="Khoảng thời gian báo cáo">
                <div className="col-6 col-md-auto">
                    <Form.Label htmlFor="report-from" className="small mb-1">Từ ngày</Form.Label>
                    <Form.Control id="report-from" type="date" value={draft.from} onChange={(event) => change('from')(event.target.value)} />
                </div>
                <div className="col-6 col-md-auto">
                    <Form.Label htmlFor="report-to" className="small mb-1">Đến ngày</Form.Label>
                    <Form.Control id="report-to" type="date" value={draft.to} onChange={(event) => change('to')(event.target.value)} />
                </div>
                {tab.grouped && (
                    <div className="col-6 col-md-auto">
                        <FilterSelect label="Nhóm số liệu" allLabel="Tự chọn nhóm" value={draft.group} options={groups} onChange={change('group')} />
                    </div>
                )}
                <div className="col-auto">
                    <Button type="submit" variant="dark">Xem báo cáo</Button>
                </div>
            </Form>

            {/* key: đổi tab thì bỏ dữ liệu của báo cáo cũ, tránh vẽ sai cấu trúc. */}
            <ReportView key={tab.key} tab={tab} params={params} />
        </>
    );
}
