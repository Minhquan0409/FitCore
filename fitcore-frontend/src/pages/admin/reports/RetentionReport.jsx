import { lazy, Suspense } from 'react';
import { Col, Row } from 'react-bootstrap';
import { Link } from 'react-router';
import Card from '../../../components/Card';
import DataTable from '../../../components/DataTable';
import FilterSelect from '../../../components/FilterSelect';
import Pager from '../../../components/Pager';
import { EmptyState, ErrorState, LoadingState } from '../../../components/States';
import StatTile from '../../../components/StatTile';
import StatusBadge from '../../../components/StatusBadge';
import usePagedList from '../../../hooks/usePagedList';
import { formatBucket, formatDate, formatDateTime, formatPercent } from '../../../lib/format';

const BarChart = lazy(() => import('../../../components/BarChart'));

/** Danh sách tính tại hôm nay, không theo khoảng ngày của báo cáo. */
function AtRiskMembers() {
    const list = usePagedList('/api/admin/reports/retention/at-risk', { reason: '' });
    const thresholds = list.data?.thresholds;

    const renderRow = (member) => (
        <tr key={member.id}>
            <td>
                <Link to={`/admin/members/${member.id}`}>{member.name}</Link>
                <div className="small text-secondary">{member.member_code}</div>
            </td>
            <td className="text-nowrap">{member.phone ?? '—'}</td>
            <td>{member.trainer ?? '—'}</td>
            <td className="text-nowrap">{member.last_visit ? formatDateTime(member.last_visit) : 'Chưa từng'}</td>
            <td className="text-nowrap">{formatDate(member.end_date)}</td>
            <td>
                <div className="d-flex flex-wrap gap-1">
                    {member.reasons.map((reason) => <StatusBadge key={reason.value} status={reason} />)}
                </div>
            </td>
        </tr>
    );

    return (
        <Card title="Hội viên có nguy cơ nghỉ tập">
            {thresholds && (
                <p className="small text-secondary">
                    Tính đến hôm nay. Lâu không đến: đang có gói nhưng đã {thresholds.inactive_days} ngày không check-in. Sắp hết hạn: còn
                    tối đa {thresholds.expiring_days} ngày, chưa mua tiếp. Vừa hết hạn: hết gói trong {thresholds.grace_days} ngày qua.
                </p>
            )}
            <Row className="mb-3">
                <Col sm={6} md={4}>
                    <FilterSelect label="Lọc theo lý do" allLabel="Mọi lý do" value={list.filters.reason} options={list.data?.reasons} onChange={(value) => list.filter('reason', value)} />
                </Col>
            </Row>

            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    <DataTable
                        headers={['Hội viên', 'Điện thoại', 'Huấn luyện viên', 'Lần đến cuối', 'Hết hạn', 'Lý do']}
                        rows={list.data.data}
                        renderRow={renderRow}
                        emptyMessage="Không có hội viên nào trong diện này."
                    />
                    <Pager meta={list.data.meta} noun="hội viên" onPage={list.goTo} />
                </>
            )}
        </Card>
    );
}

export default function RetentionReport({ data }) {
    const months = data.series.filter((month) => month.due > 0);

    return (
        <>
            <Row className="g-3 mb-4">
                <StatTile label="Tỷ lệ gia hạn" value={formatPercent(data.rate)} note={`${data.renewed}/${data.due} gói đến hạn đã gia hạn`} />
                <StatTile label="Chưa đủ thời gian" value={data.pending} note={`Gói hết hạn chưa quá ${data.grace_days} ngày, chưa tính vào tỷ lệ`} />
            </Row>

            <p className="small text-secondary">
                Gia hạn là mua gói cùng nhóm trong {data.grace_days} ngày sau khi hết hạn. Gym và Combo chung một nhóm, mỗi bộ môn một
                nhóm; gói PT không tính.
            </p>

            <Row>
                <Col lg={7}>
                    <Card title="Tỷ lệ gia hạn theo tháng hết hạn">
                        {months.length === 0 ? (
                            <EmptyState message="Chưa có gói đến hạn trong khoảng này." />
                        ) : (
                            <Suspense fallback={<LoadingState />}>
                                <BarChart
                                    title="Biểu đồ tỷ lệ gia hạn"
                                    categoryHeader="Tháng"
                                    valueHeader="Tỷ lệ gia hạn"
                                    formatValue={(value) => formatPercent(value)}
                                    points={months.map(({ bucket, rate }) => ({ label: formatBucket(bucket), value: rate }))}
                                />
                            </Suspense>
                        )}
                    </Card>
                </Col>
                <Col lg={5}>
                    <Card title="Theo loại gói">
                        <DataTable
                            headers={['Loại gói', 'Đến hạn', 'Đã gia hạn', 'Tỷ lệ']}
                            rows={data.by_category.filter((row) => row.due > 0)}
                            emptyMessage="Chưa có gói đến hạn trong khoảng này."
                            renderRow={(row) => (
                                <tr key={row.category.value}>
                                    <td><StatusBadge status={row.category} /></td>
                                    <td>{row.due}</td>
                                    <td>{row.renewed}</td>
                                    <td>{formatPercent(row.rate)}</td>
                                </tr>
                            )}
                        />
                    </Card>
                </Col>
            </Row>

            <AtRiskMembers />
        </>
    );
}
