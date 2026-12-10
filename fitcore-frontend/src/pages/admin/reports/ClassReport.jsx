import { Row } from 'react-bootstrap';
import Card from '../../../components/Card';
import DataTable from '../../../components/DataTable';
import StatTile from '../../../components/StatTile';
import { formatPercent } from '../../../lib/format';

export default function ClassReport({ data }) {
    const { totals, classes } = data;

    return (
        <>
            <Row className="g-3 mb-4">
                <StatTile label="Buổi học" value={totals.sessions} note={`${totals.cancelled_sessions} buổi đã hủy`} />
                <StatTile label="Chỗ đã đặt" value={`${totals.booked}/${totals.capacity}`} note={`${totals.cancelled_bookings} lượt đặt đã hủy`} />
                <StatTile label="Tỷ lệ lấp đầy" value={formatPercent(totals.fill_rate)} note="Trên các buổi chưa hủy" />
            </Row>

            <Card title="Đăng ký theo bộ môn">
                <DataTable
                    headers={['Bộ môn', 'Buổi học', 'Buổi đã hủy', 'Sức chứa', 'Đã đặt', 'Lượt hủy đặt', 'Tỷ lệ lấp đầy']}
                    rows={classes}
                    emptyMessage="Chưa có bộ môn nào."
                    renderRow={(row) => (
                        <tr key={row.id}>
                            <td>{row.name}</td>
                            <td>{row.sessions}</td>
                            <td>{row.cancelled_sessions}</td>
                            <td>{row.capacity}</td>
                            <td>{row.booked}</td>
                            <td>{row.cancelled_bookings}</td>
                            <td>{formatPercent(row.fill_rate)}</td>
                        </tr>
                    )}
                />
            </Card>
        </>
    );
}
