import { lazy, Suspense } from 'react';
import { Col, Row } from 'react-bootstrap';
import { Link } from 'react-router';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import { ErrorState, LoadingState } from '../../components/States';
import StatTile from '../../components/StatTile';
import useFetch from '../../hooks/useFetch';

// Chart.js chỉ được tải khi cần vẽ biểu đồ.
const BarChart = lazy(() => import('../../components/BarChart'));

/** Số liệu của huấn luyện viên đang đăng nhập, lấy từ database qua /api/trainer/dashboard. */
export default function TrainerOverview() {
    const summary = useFetch('/api/trainer/dashboard');

    if (summary.error) {
        return <ErrorState message={summary.error} onRetry={summary.reload} />;
    }

    if (!summary.data) {
        return <LoadingState />;
    }

    const data = summary.data.data;

    return (
        <>
            <Row className="g-3 mb-4">
                <StatTile label="Hội viên phụ trách" value={data.members} note="Đang hoạt động" to="/trainer/members" />
                <StatTile label="Chưa có kế hoạch tập" value={data.without_workout_plan} note="Chưa có kế hoạch đang áp dụng" />
                <StatTile label="Chưa có thực đơn" value={data.without_nutrition_plan} note="Chưa có kế hoạch đang áp dụng" />
                <StatTile label="Lâu chưa đo tiến độ" value={data.stale_progress} note={`Quá ${data.stale_progress_days} ngày chưa có số đo`} />
                <StatTile label="Buổi PT tháng này" value={data.pt_sessions_this_month} note="Không tính buổi đã hoàn lại" />
            </Row>

            <Row>
                <Col lg={7}>
                    <Card title="Buổi PT 6 tháng gần nhất">
                        <Suspense fallback={<LoadingState />}>
                            <BarChart
                                title="Biểu đồ số buổi PT đã ghi nhận theo tháng"
                                categoryHeader="Tháng"
                                valueHeader="Buổi PT"
                                points={data.pt_sessions_by_month.map(({ month, count }) => ({ label: month.split('-').reverse().join('/'), value: count }))}
                            />
                        </Suspense>
                    </Card>
                </Col>
                <Col lg={5}>
                    <Card title="Hội viên cần chú ý">
                        <DataTable
                            headers={['Hội viên', 'Lý do']}
                            rows={data.attention}
                            emptyMessage="Mọi hội viên đều có kế hoạch tập và số đo gần đây."
                            renderRow={(member) => (
                                <tr key={member.id}>
                                    <td className="text-nowrap"><Link to={`/trainer/members/${member.id}`}>{member.name}</Link><div className="small text-secondary">{member.member_code}</div></td>
                                    <td className="small">{member.reasons.join('; ')}</td>
                                </tr>
                            )}
                        />
                    </Card>
                </Col>
            </Row>
        </>
    );
}
