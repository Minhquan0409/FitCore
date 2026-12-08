import { useState } from 'react';
import { Col, Form, Row } from 'react-bootstrap';
import Card from '../../components/Card';
import FilterSelect from '../../components/FilterSelect';
import Flash from '../../components/Flash';
import Pager from '../../components/Pager';
import SearchForm from '../../components/SearchForm';
import { ErrorState, LoadingState } from '../../components/States';
import useFetch from '../../hooks/useFetch';
import usePagedList from '../../hooks/usePagedList';
import AttendanceTable from './AttendanceTable';
import CheckInPanel from './CheckInPanel';

const SUMMARY = [
    ['today', 'Lượt vào hôm nay'],
    ['inside', 'Đang tập'],
    ['forgotten', 'Quên check-out'],
];

export default function Attendances() {
    const list = usePagedList('/api/admin/attendances', { search: '', state: '', date: '' });
    const meta = useFetch('/api/meta');
    const [flash, setFlash] = useState(null);

    const done = async (result) => {
        setFlash(result);
        await list.reload();
    };

    const error = list.error ?? meta.error;
    const retry = () => {
        list.reload();
        meta.reload();
    };

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            {list.data && (
                <Row>
                    {SUMMARY.map(([key, label]) => (
                        <Col sm={4} key={key}>
                            <Card>
                                <div className="text-secondary small">{label}</div>
                                <div className="fs-3 fw-bold" data-testid={`summary-${key}`}>{list.data.summary[key]}</div>
                            </Card>
                        </Col>
                    ))}
                </Row>
            )}

            <CheckInPanel onDone={done} />

            <Card title="Lịch sử điểm danh">
                <Row className="g-2 mb-3">
                    <Col md={6}>
                        <SearchForm label="Tìm trong lịch sử" placeholder="Mã hoặc tên hội viên" onSearch={(value) => list.filter('search', value)} />
                    </Col>
                    <Col sm={6} md={3}>
                        <Form.Control type="date" aria-label="Lọc theo ngày" value={list.filters.date} onChange={(event) => list.filter('date', event.target.value)} />
                    </Col>
                    <Col sm={6} md={3}>
                        <FilterSelect label="Lọc theo trạng thái" allLabel="Mọi trạng thái" value={list.filters.state} options={meta.data?.attendance_states} onChange={(value) => list.filter('state', value)} />
                    </Col>
                </Row>

                {error && <ErrorState message={error} onRetry={retry} />}
                {!error && !list.data && <LoadingState />}
                {!error && list.data && (
                    <>
                        <AttendanceTable rows={list.data.data} showMember emptyMessage="Không có lượt điểm danh phù hợp." onDone={done} />
                        <Pager meta={list.data.meta} noun="lượt" onPage={list.goTo} />
                    </>
                )}
            </Card>
        </>
    );
}
