import { lazy, Suspense } from 'react';
import { Col, Row } from 'react-bootstrap';
import Card from '../../../components/Card';
import DataTable from '../../../components/DataTable';
import { LoadingState } from '../../../components/States';
import StatTile from '../../../components/StatTile';
import StatusBadge from '../../../components/StatusBadge';
import { formatBucket } from '../../../lib/format';

const BarChart = lazy(() => import('../../../components/BarChart'));
const LineChart = lazy(() => import('../../../components/LineChart'));

export default function MemberReport({ data }) {
    const growth = data.growth.map(({ bucket, new: added, total }) => ({ label: formatBucket(bucket), added, total }));

    return (
        <>
            <Row className="g-3 mb-4">
                <StatTile label="Tổng hội viên" value={data.total} note={`${data.active} hoạt động, ${data.inactive} ngừng`} to="/admin/members" />
                <StatTile label="Hội viên mới" value={data.new_in_range} note="Theo ngày tham gia, trong khoảng đã chọn" />
                <StatTile label="Đang có gói tập" value={data.with_active_plan} note={`${data.without_active_plan} hội viên hoạt động chưa có gói`} />
                <StatTile label="Gói sắp hết hạn" value={data.expiring_subscriptions.count} note={`Trong ${data.expiring_subscriptions.days} ngày tới`} />
            </Row>

            <Row>
                <Col lg={6}>
                    <Card title="Hội viên mới theo tháng">
                        <Suspense fallback={<LoadingState />}>
                            <BarChart title="Biểu đồ hội viên mới" categoryHeader="Tháng" valueHeader="Hội viên mới" points={growth.map(({ label, added }) => ({ label, value: added }))} />
                        </Suspense>
                    </Card>
                </Col>
                <Col lg={6}>
                    <Card title="Tổng hội viên lũy kế">
                        <Suspense fallback={<LoadingState />}>
                            <LineChart title="Biểu đồ tăng trưởng hội viên" categoryHeader="Tháng" valueHeader="Tổng hội viên" points={growth.map(({ label, total }) => ({ label, value: total }))} />
                        </Suspense>
                    </Card>
                </Col>
            </Row>

            <Row>
                <Col lg={6}>
                    <Card title="Theo giới tính">
                        <DataTable
                            headers={['Giới tính', 'Hội viên']}
                            rows={data.by_gender}
                            emptyMessage="Chưa có hội viên."
                            renderRow={(row) => <tr key={row.gender.value}><td>{row.gender.label}</td><td>{row.count}</td></tr>}
                        />
                    </Card>
                </Col>
                <Col lg={6}>
                    <Card title="Gói đang hiệu lực theo loại">
                        <DataTable
                            headers={['Loại gói', 'Gói đang hiệu lực']}
                            rows={data.plans_by_category}
                            emptyMessage="Chưa có gói tập đang hiệu lực."
                            renderRow={(row) => <tr key={row.category.value}><td><StatusBadge status={row.category} /></td><td>{row.count}</td></tr>}
                        />
                    </Card>
                </Col>
            </Row>
        </>
    );
}
