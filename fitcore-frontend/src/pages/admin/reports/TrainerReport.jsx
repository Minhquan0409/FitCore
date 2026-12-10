import { Link } from 'react-router';
import Card from '../../../components/Card';
import DataTable from '../../../components/DataTable';
import { formatPercent } from '../../../lib/format';

export default function TrainerReport({ data }) {
    return (
        <Card title="Hoạt động huấn luyện viên">
            <DataTable
                headers={['Huấn luyện viên', 'Hội viên phụ trách', 'Buổi PT', 'Buổi lớp', 'Chỗ đã đặt', 'Tỷ lệ lấp đầy']}
                rows={data.trainers}
                emptyMessage="Chưa có huấn luyện viên."
                renderRow={(row) => (
                    <tr key={row.id}>
                        <td>
                            <Link to={`/admin/trainers/${row.id}`}>{row.name}</Link>{' '}
                            <span className="text-secondary small">{row.trainer_code}{row.active ? '' : ' · ngừng hoạt động'}</span>
                        </td>
                        <td>{row.members}</td>
                        <td>{row.pt_sessions}</td>
                        <td>{row.class_sessions}</td>
                        <td>{row.class_booked}</td>
                        <td>{formatPercent(row.fill_rate)}</td>
                    </tr>
                )}
            />
        </Card>
    );
}
