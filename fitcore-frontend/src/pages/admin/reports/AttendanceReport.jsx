import { lazy, Suspense } from 'react';
import { Col, Row } from 'react-bootstrap';
import Card from '../../../components/Card';
import DataTable from '../../../components/DataTable';
import { LoadingState } from '../../../components/States';
import StatTile from '../../../components/StatTile';
import { formatBucket, formatDuration } from '../../../lib/format';

const BarChart = lazy(() => import('../../../components/BarChart'));

export default function AttendanceReport({ data }) {
    return (
        <>
            <Row className="g-3 mb-4">
                <StatTile label="Lượt check-in" value={data.visits} note={`${data.unique_members} hội viên khác nhau`} />
                <StatTile label="Trung bình mỗi ngày" value={data.average_per_day} note="Lượt check-in" />
                <StatTile label="Thời gian tập trung bình" value={formatDuration(data.average_minutes)} note="Chỉ tính lượt đã check-out" />
                <StatTile label="Quên check-out" value={data.forgotten_check_outs} note="Lượt đã qua ngày mà chưa check-out" />
            </Row>

            <Card title="Lượt check-in theo thời gian">
                <Suspense fallback={<LoadingState />}>
                    <BarChart title="Biểu đồ lượt check-in" categoryHeader="Thời gian" valueHeader="Lượt check-in" points={data.series.map(({ bucket, visits }) => ({ label: formatBucket(bucket), value: visits }))} />
                </Suspense>
            </Card>

            <Row>
                <Col lg={7}>
                    <Card title="Giờ cao điểm">
                        <Suspense fallback={<LoadingState />}>
                            <BarChart title="Biểu đồ lượt check-in theo giờ" categoryHeader="Giờ" valueHeader="Lượt check-in" points={data.by_hour.map(({ hour, visits }) => ({ label: `${hour}h`, value: visits }))} />
                        </Suspense>
                    </Card>
                </Col>
                <Col lg={5}>
                    <Card title="Hội viên tập nhiều nhất">
                        <DataTable
                            headers={['Hội viên', 'Lượt']}
                            rows={data.top_members}
                            emptyMessage="Chưa có lượt điểm danh trong khoảng này."
                            renderRow={(row) => <tr key={row.id}><td>{row.name} <span className="text-secondary small">{row.member_code}</span></td><td>{row.visits}</td></tr>}
                        />
                    </Card>
                </Col>
            </Row>
        </>
    );
}
