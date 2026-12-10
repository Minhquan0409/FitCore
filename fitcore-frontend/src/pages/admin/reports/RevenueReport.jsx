import { lazy, Suspense } from 'react';
import { Col, Row } from 'react-bootstrap';
import Card from '../../../components/Card';
import DataTable from '../../../components/DataTable';
import { LoadingState } from '../../../components/States';
import StatTile from '../../../components/StatTile';
import StatusBadge from '../../../components/StatusBadge';
import { formatBucket, formatMoney } from '../../../lib/format';

const BarChart = lazy(() => import('../../../components/BarChart'));

/** Chỉ gồm giao dịch đã thanh toán; hoàn tiền được báo riêng. */
export default function RevenueReport({ data }) {
    return (
        <>
            <Row className="g-3 mb-4">
                <StatTile label="Doanh thu" value={formatMoney(data.total)} note={`${data.payments} giao dịch đã thanh toán`} />
                <StatTile label="Trung bình mỗi giao dịch" value={formatMoney(data.average)} note="Chỉ tính giao dịch đã thanh toán" />
                <StatTile label="Đã hoàn tiền" value={formatMoney(data.refunded.total)} note={`${data.refunded.payments} giao dịch, không tính vào doanh thu`} />
            </Row>

            <Card title={data.group === 'month' ? 'Doanh thu theo tháng' : 'Doanh thu theo ngày'}>
                <Suspense fallback={<LoadingState />}>
                    <BarChart
                        title="Biểu đồ doanh thu"
                        categoryHeader={data.group === 'month' ? 'Tháng' : 'Ngày'}
                        valueHeader="Doanh thu"
                        formatValue={(value) => formatMoney(value)}
                        points={data.series.map(({ bucket, amount }) => ({ label: formatBucket(bucket), value: Number(amount) }))}
                    />
                </Suspense>
            </Card>

            <Row>
                <Col lg={6}>
                    <Card title="Theo phương thức thanh toán">
                        <DataTable
                            headers={['Phương thức', 'Giao dịch', 'Doanh thu']}
                            rows={data.by_method}
                            emptyMessage="Chưa có giao dịch đã thanh toán trong khoảng này."
                            renderRow={(row) => (
                                <tr key={row.method.value}>
                                    <td><StatusBadge status={row.method} /></td>
                                    <td>{row.payments}</td>
                                    <td>{formatMoney(row.amount)}</td>
                                </tr>
                            )}
                        />
                    </Card>
                </Col>
                <Col lg={6}>
                    <Card title="Theo loại gói">
                        <DataTable
                            headers={['Loại gói', 'Giao dịch', 'Doanh thu']}
                            rows={data.by_category}
                            emptyMessage="Chưa có giao dịch đã thanh toán trong khoảng này."
                            renderRow={(row) => (
                                <tr key={row.category.value}>
                                    <td><StatusBadge status={row.category} /></td>
                                    <td>{row.payments}</td>
                                    <td>{formatMoney(row.amount)}</td>
                                </tr>
                            )}
                        />
                    </Card>
                </Col>
            </Row>

            <Card title="Gói bán chạy nhất">
                <DataTable
                    headers={['Gói', 'Giao dịch', 'Doanh thu']}
                    rows={data.top_plans}
                    emptyMessage="Chưa có giao dịch đã thanh toán trong khoảng này."
                    renderRow={(row) => (
                        <tr key={row.plan}>
                            <td>{row.plan}</td>
                            <td>{row.payments}</td>
                            <td>{formatMoney(row.amount)}</td>
                        </tr>
                    )}
                />
            </Card>
        </>
    );
}
