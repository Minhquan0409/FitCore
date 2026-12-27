import { useState } from 'react';
import { Button, Col, Form, Modal, Row, Table } from 'react-bootstrap';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import FilterSelect from '../../components/FilterSelect';
import Pager from '../../components/Pager';
import SearchForm from '../../components/SearchForm';
import { ErrorState, LoadingState } from '../../components/States';
import usePagedList from '../../hooks/usePagedList';
import { formatDateTime } from '../../lib/format';

/** Một dòng nhật ký: giá trị trước và sau, lý do, địa chỉ IP. */
function LogDetail({ log, onClose }) {
    return (
        <Modal show onHide={onClose} size="lg" aria-labelledby="log-detail-title">
            <Modal.Header closeButton closeLabel="Đóng">
                <Modal.Title id="log-detail-title" as="h2" className="h5">{log.action_label}</Modal.Title>
            </Modal.Header>
            <Modal.Body>
                <dl className="row mb-0">
                    <dt className="col-sm-3">Thời gian</dt>
                    <dd className="col-sm-9">{formatDateTime(log.at)}</dd>
                    <dt className="col-sm-3">Người thực hiện</dt>
                    <dd className="col-sm-9">{log.actor ? `${log.actor.name} (${log.actor.email})` : 'Hệ thống'}</dd>
                    <dt className="col-sm-3">Đối tượng</dt>
                    <dd className="col-sm-9">{log.subject ?? '—'}</dd>
                    <dt className="col-sm-3">Lý do</dt>
                    <dd className="col-sm-9">{log.reason ?? '—'}</dd>
                    <dt className="col-sm-3">Địa chỉ IP</dt>
                    <dd className="col-sm-9">{log.ip_address ?? '—'}</dd>
                </dl>

                {log.changes.length > 0 && (
                    <Table responsive size="sm" className="mt-3 mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Trường</th>
                                <th scope="col">Trước</th>
                                <th scope="col">Sau</th>
                            </tr>
                        </thead>
                        <tbody>
                            {log.changes.map((change) => (
                                <tr key={change.label}>
                                    <th scope="row" className="fw-normal">{change.label}</th>
                                    <td className="text-break">{change.before ?? '—'}</td>
                                    <td className="text-break">{change.after ?? '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Modal.Body>
        </Modal>
    );
}

/** Nhật ký thao tác, chỉ đọc. Nhãn thao tác và giá trị do máy chủ trả về. */
export default function ActivityLogs() {
    const list = usePagedList('/api/admin/activity-logs', { from: '', to: '', group: '', search: '' });
    const [selected, setSelected] = useState(null);

    const renderRow = (log) => (
        <tr key={log.id}>
            <td className="text-nowrap">{formatDateTime(log.at)}</td>
            <td>{log.actor?.name ?? 'Hệ thống'}</td>
            <td>{log.action_label}</td>
            <td>{log.subject ?? '—'}</td>
            <td className="text-end">
                <Button size="sm" variant="outline-secondary" onClick={() => setSelected(log)}>Chi tiết</Button>
            </td>
        </tr>
    );

    const dateInput = (name, label) => (
        <Col sm={6} md={3} lg={2}>
            <Form.Label htmlFor={`log-${name}`} className="small mb-1">{label}</Form.Label>
            <Form.Control id={`log-${name}`} type="date" value={list.filters[name]} isInvalid={Boolean(list.fields[name])} onChange={(event) => list.filter(name, event.target.value)} />
        </Col>
    );

    return (
        <>
            <Card title="Nhật ký thao tác">
                <Row className="g-2 align-items-end mb-3">
                    <Col lg={5}>
                        <SearchForm label="Tìm người thực hiện" placeholder="Tên hoặc email người thực hiện" onSearch={(value) => list.filter('search', value)} />
                    </Col>
                    <Col sm={12} md={6} lg={3}>
                        <FilterSelect label="Lọc theo nhóm thao tác" allLabel="Mọi nhóm thao tác" value={list.filters.group} options={list.data?.groups} onChange={(value) => list.filter('group', value)} />
                    </Col>
                    {dateInput('from', 'Từ ngày')}
                    {dateInput('to', 'Đến ngày')}
                </Row>

                {list.error && <ErrorState message={Object.values(list.fields)[0] ?? list.error} onRetry={list.reload} />}
                {!list.error && !list.data && <LoadingState />}
                {!list.error && list.data && (
                    <>
                        <DataTable
                            headers={['Thời gian', 'Người thực hiện', 'Thao tác', 'Đối tượng', 'Chi tiết']}
                            rows={list.data.data}
                            renderRow={renderRow}
                            emptyMessage="Không có thao tác phù hợp."
                        />
                        <Pager meta={list.data.meta} noun="thao tác" onPage={list.goTo} />
                    </>
                )}
            </Card>

            {selected && <LogDetail log={selected} onClose={() => setSelected(null)} />}
        </>
    );
}
