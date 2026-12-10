import { lazy, Suspense } from 'react';
import { Col, Row } from 'react-bootstrap';
import { Link } from 'react-router';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import { ErrorState, LoadingState } from '../../components/States';
import StatTile from '../../components/StatTile';
import useFetch from '../../hooks/useFetch';
import { formatBucket, formatMoney } from '../../lib/format';

// Chart.js chỉ được tải khi cần vẽ biểu đồ.
const BarChart = lazy(() => import('../../components/BarChart'));

/** Số liệu quản trị, lấy từ database qua /api/admin/dashboard. */
export default function AdminOverview() {
    const summary = useFetch('/api/admin/dashboard');

    if (summary.error) {
        return <ErrorState message={summary.error} onRetry={summary.reload} />;
    }

    if (!summary.data) {
        return <LoadingState />;
    }

    const { members, trainers, plans, member_growth: growth, trainer_load: load, revenue, attendance, subscriptions, classes } = summary.data.data;

    return (
        <>
            <Row className="g-3 mb-4">
                <StatTile label="Hội viên đang hoạt động" value={members.active} note={`Tổng ${members.total}, ngừng ${members.inactive}`} to="/admin/members?status=active" />
                <StatTile label="Hội viên mới tháng này" value={members.new_this_month} note="Theo ngày tham gia" />
                <StatTile label="Chưa có huấn luyện viên" value={members.without_trainer} note="Hội viên đang hoạt động" to="/admin/members?trainer=none&status=active" />
                <StatTile label="Huấn luyện viên đang hoạt động" value={trainers.active} note={`Tổng ${trainers.total}`} to="/admin/trainers" />
                <StatTile label="Gói tập đang áp dụng" value={plans.active} note={`Tổng ${plans.total}`} to="/admin/plans" />
            </Row>

            <Row className="g-3 mb-4">
                <StatTile label="Doanh thu tháng này" value={formatMoney(revenue.this_month)} note={`Tháng trước ${formatMoney(revenue.last_month)}`} to="/admin/reports" />
                <StatTile label="Check-in hôm nay" value={attendance.today} note={`${attendance.inside} hội viên đang tập`} to="/admin/attendances" />
                <StatTile label="Gói tập đang hiệu lực" value={subscriptions.active} note={`${subscriptions.expiring.count} gói hết hạn trong ${subscriptions.expiring.days} ngày`} />
                <StatTile label="Chờ thanh toán" value={subscriptions.pending_payments} note="Giao dịch chưa được xác nhận" to="/admin/payments" />
                <StatTile label="Buổi lớp hôm nay" value={classes.sessions_today} note="Không tính buổi đã hủy" to="/admin/class-sessions" />
            </Row>

            <Card title="Doanh thu 6 tháng gần nhất" actions={<Link to="/admin/reports" className="small">Xem báo cáo</Link>}>
                <Suspense fallback={<LoadingState />}>
                    <BarChart
                        title="Biểu đồ doanh thu theo tháng"
                        categoryHeader="Tháng"
                        valueHeader="Doanh thu"
                        formatValue={(value) => formatMoney(value)}
                        points={revenue.series.map(({ bucket, amount }) => ({ label: formatBucket(bucket), value: Number(amount) }))}
                    />
                </Suspense>
            </Card>

            <Row>
                <Col lg={7}>
                    <Card title="Hội viên mới 6 tháng gần nhất">
                        <Suspense fallback={<LoadingState />}>
                            <BarChart
                                title="Biểu đồ số hội viên mới theo tháng"
                                categoryHeader="Tháng"
                                valueHeader="Hội viên mới"
                                points={growth.map(({ month, count }) => ({ label: month.split('-').reverse().join('/'), value: count }))}
                            />
                        </Suspense>
                    </Card>
                </Col>
                <Col lg={5}>
                    <Card title="Huấn luyện viên phụ trách nhiều nhất">
                        <DataTable
                            headers={['Huấn luyện viên', 'Hội viên']}
                            rows={load}
                            emptyMessage="Chưa có huấn luyện viên đang hoạt động."
                            renderRow={(trainer) => (
                                <tr key={trainer.id}>
                                    <td><Link to={`/admin/trainers/${trainer.id}`}>{trainer.name}</Link></td>
                                    <td>{trainer.members}</td>
                                </tr>
                            )}
                        />
                    </Card>
                </Col>
            </Row>
        </>
    );
}
