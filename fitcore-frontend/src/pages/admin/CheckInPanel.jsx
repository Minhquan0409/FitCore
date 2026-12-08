import { useState } from 'react';
import { Button } from 'react-bootstrap';
import { http, parseError } from '../../api/client';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import SearchForm from '../../components/SearchForm';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import useFetch from '../../hooks/useFetch';

/** Quầy lễ tân: tìm hội viên rồi check-in. Máy chủ quyết định ai đủ điều kiện. */
export default function CheckInPanel({ onDone }) {
    const [search, setSearch] = useState('');

    return (
        <Card title="Check-in">
            <SearchForm label="Tìm hội viên để check-in" placeholder="Mã hội viên, tên, email hoặc số điện thoại" onSearch={setSearch} />
            {search && <Results key={search} search={search} onDone={onDone} />}
        </Card>
    );
}

function Results({ search, onDone }) {
    const members = useFetch('/api/admin/members', { search });
    const [busy, setBusy] = useState(null);

    const checkIn = async (member) => {
        setBusy(member.id);
        let flash = { variant: 'success', message: `Đã check-in ${member.name} (${member.member_code}).` };

        try {
            await http.post(`/api/admin/members/${member.id}/attendances`);
        } catch (failure) {
            const { message, fields } = parseError(failure);
            flash = { variant: 'danger', message: `${member.member_code}: ${fields.member ?? message}` };
        }

        await onDone(flash);
        setBusy(null);
    };

    if (members.error) {
        return <div className="mt-3"><ErrorState message={members.error} onRetry={members.reload} /></div>;
    }

    if (!members.data) {
        return <LoadingState />;
    }

    const { data, meta } = members.data;

    return (
        <div className="mt-3">
            <DataTable
                headers={['Mã', 'Họ tên', 'Số điện thoại', 'Tài khoản', 'Thao tác']}
                rows={data}
                emptyMessage="Không tìm thấy hội viên."
                renderRow={(member) => (
                    <tr key={member.id}>
                        <td className="text-nowrap">{member.member_code}</td>
                        <td className="text-nowrap">{member.name}</td>
                        <td className="text-nowrap">{member.phone ?? '—'}</td>
                        <td><StatusBadge status={member.status} /></td>
                        <td className="text-end">
                            <Button size="sm" disabled={busy !== null} onClick={() => checkIn(member)} aria-label={`Check-in ${member.member_code}`}>Check-in</Button>
                        </td>
                    </tr>
                )}
            />
            {meta.total > data.length && (
                <p className="small text-secondary mt-2 mb-0">Còn {meta.total - data.length} hội viên khác khớp từ khóa, hãy nhập cụ thể hơn.</p>
            )}
        </div>
    );
}
