import { lazy, Suspense } from 'react';
import { Col, Row } from 'react-bootstrap';
import { Link } from 'react-router';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import { ErrorState, LoadingState } from '../../components/States';
import useFetch from '../../hooks/useFetch';

// Chart.js chỉ được tải khi cần vẽ biểu đồ.
const BarChart = lazy(() => import('../../components/BarChart'));

function StatTile({ label, value, note, to }) {
    return (
        <Col sm={6} xl>
            <section className="card h-100">
                <div className="card-body">
                    <h2 className="h6 text-secondary fw-normal">{label}</h2>
                    <p className="fc-stat-value mb-1">{value}</p>
                    <p className="small text-secondary mb-0">{note}</p>
                    {to && <Link to={to} className="stretched-link small" aria-label={`Xem danh sách: ${label}`}>Xem danh sách</Link>}
                </div>
            </section>
        </Col>
    );
}

/** Số liệu quản trị, lấy từ database qua /api/admin/dashboard. */
export default function AdminOverview() {
    const summary = useFetch('/api/admin/dashboard');

    if (summary.error) {
        return <ErrorState message={summary.error} onRetry={summary.reload} />;
    }

    if (!summary.data) {
        return <LoadingState />;
    }

    const { members, trainers, plans, member_growth: growth, trainer_load: load } = summary.data.data;

    return (
        <>
            <Row className="g-3 mb-4">
                <StatTile label="Hội viên đang hoạt động" value={members.active} note={`Tổng ${members.total}, ngừng ${members.inactive}`} to="/admin/members?status=active" />
                <StatTile label="Hội viên mới tháng này" value={members.new_this_month} note="Theo ngày tham gia" />
                <StatTile label="Chưa có huấn luyện viên" value={members.without_trainer} note="Hội viên đang hoạt động" to="/admin/members?trainer=none&status=active" />
                <StatTile label="Huấn luyện viên đang hoạt động" value={trainers.active} note={`Tổng ${trainers.total}`} to="/admin/trainers" />
                <StatTile label="Gói tập đang áp dụng" value={plans.active} note={`Tổng ${plans.total}`} to="/admin/plans" />
            </Row>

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
