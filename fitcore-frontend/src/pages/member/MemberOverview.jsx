import { lazy, Suspense } from 'react';
import { Alert, Col, Row } from 'react-bootstrap';
import { Link } from 'react-router';
import Card from '../../components/Card';
import { ErrorState, LoadingState } from '../../components/States';
import StatTile from '../../components/StatTile';
import StatusBadge from '../../components/StatusBadge';
import useFetch from '../../hooks/useFetch';
import { formatDate, formatDateTime } from '../../lib/format';

// Chart.js chỉ được tải khi cần vẽ biểu đồ.
const BarChart = lazy(() => import('../../components/BarChart'));

/** Số liệu của hội viên đang đăng nhập, lấy từ database qua /api/my/dashboard. */
export default function MemberOverview() {
    const summary = useFetch('/api/my/dashboard');

    if (summary.error) {
        return <ErrorState message={summary.error} onRetry={summary.reload} />;
    }

    if (!summary.data) {
        return <LoadingState />;
    }

    const { subscriptions, attendance, workout, nutrition, progress, trainer_name: trainer, has_pending_order: pending, has_suspended: suspended } = summary.data.data;
    const soonest = subscriptions[0];
    const ptRemaining = subscriptions.filter((item) => item.pt_remaining !== null).reduce((sum, item) => sum + item.pt_remaining, 0);
    const hasPt = subscriptions.some((item) => item.pt_remaining !== null);
    const change = progress.weight_change_kg;

    return (
        <>
            {pending && <Alert variant="warning">Bạn có một đơn gói tập đang chờ thanh toán. <Link to="/my/membership">Xử lý đơn</Link></Alert>}
            {suspended && <Alert variant="warning">Gói tập của bạn đang tạm ngưng. Hãy liên hệ quầy để mở lại.</Alert>}

            <Row className="g-3 mb-4">
                <StatTile label="Gói tập còn hiệu lực" value={soonest ? `${soonest.days_left} ngày` : 'Chưa có'} note={soonest ? `${soonest.plan_name}, hết hạn ${formatDate(soonest.end_date)}` : 'Chọn gói để bắt đầu tập'} to="/my/membership" />
                <StatTile label="Buổi PT còn lại" value={hasPt ? ptRemaining : '—'} note={hasPt ? 'Trong các gói đang hiệu lực' : 'Chưa có gói PT'} />
                <StatTile label="Lượt tập tháng này" value={attendance.this_month} note={attendance.last_check_in ? `Gần nhất ${formatDateTime(attendance.last_check_in)}` : 'Chưa có lượt tập nào'} to="/my/attendance" />
                <StatTile label="Bài tập đã hoàn thành" value={workout ? `${workout.completed}/${workout.total}` : '—'} note={workout ? workout.title : 'Chưa có kế hoạch đang áp dụng'} to="/my/workout" />
                <StatTile
                    label="Cân nặng hiện tại"
                    value={progress.latest_weight_kg === null ? '—' : `${progress.latest_weight_kg} kg`}
                    note={change === null ? 'Chưa có số đo cân nặng' : `${change > 0 ? '+' : ''}${change} kg so với lần đầu`}
                    to="/my/progress"
                />
            </Row>

            <Row>
                <Col lg={7}>
                    <Card title="Lượt tập 6 tháng gần nhất">
                        <Suspense fallback={<LoadingState />}>
                            <BarChart
                                title="Biểu đồ số lượt tập theo tháng"
                                categoryHeader="Tháng"
                                valueHeader="Lượt tập"
                                points={attendance.by_month.map(({ month, count }) => ({ label: month.split('-').reverse().join('/'), value: count }))}
                            />
                        </Suspense>
                    </Card>
                </Col>
                <Col lg={5}>
                    <Card title="Gói đang hiệu lực">
                        {subscriptions.length === 0 ? <p className="text-secondary mb-0">Bạn chưa có gói nào còn hiệu lực.</p> : (
                            <ul className="list-unstyled mb-0">
                                {subscriptions.map((item) => (
                                    <li key={item.id} className="mb-2">
                                        {item.plan_name} <StatusBadge status={item.category} />
                                        <div className="small text-secondary">Còn {item.days_left} ngày{item.pt_remaining !== null && ` · ${item.pt_remaining} buổi PT`}</div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                    <Card title="Dinh dưỡng và huấn luyện viên">
                        <p className="mb-1">Huấn luyện viên: {trainer ?? <span className="text-secondary">chưa được phân công</span>}</p>
                        <p className="mb-0">
                            {nutrition
                                ? <>Thực đơn: <Link to="/my/nutrition">{nutrition.title}</Link> ({nutrition.calories} kcal/ngày)</>
                                : <span className="text-secondary">Chưa có thực đơn đang áp dụng.</span>}
                        </p>
                    </Card>
                </Col>
            </Row>
        </>
    );
}
