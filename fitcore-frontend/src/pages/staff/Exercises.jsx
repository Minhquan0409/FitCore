import { useState } from 'react';
import { Button, Col, Row } from 'react-bootstrap';
import { http } from '../../api/client';
import Card from '../../components/Card';
import ExerciseGuideModal from '../../components/care/ExerciseGuideModal';
import DataTable from '../../components/DataTable';
import FilterSelect from '../../components/FilterSelect';
import Flash from '../../components/Flash';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import Pager from '../../components/Pager';
import SearchForm from '../../components/SearchForm';
import { ErrorState, LoadingState } from '../../components/States';
import StatusBadge from '../../components/StatusBadge';
import useFetch from '../../hooks/useFetch';
import usePagedList from '../../hooks/usePagedList';

/** Thư viện bài tập dùng chung; Admin và huấn luyện viên thêm, sửa, ngừng áp dụng. */
export default function Exercises() {
    const list = usePagedList('/api/staff/exercises', { search: '', status: '' });
    const meta = useFetch('/api/meta');
    const [flash, setFlash] = useState(null);
    // undefined: đóng; null: thêm mới; object: đang sửa.
    const [editing, setEditing] = useState(undefined);
    const [guide, setGuide] = useState(null);

    const saved = (exercise) => {
        const isNew = editing === null;
        setEditing(undefined);
        setFlash({ variant: 'success', message: isNew ? `Đã thêm ${exercise.name}.` : `Đã cập nhật ${exercise.name}.` });
        list.reload();
    };

    const error = list.error ?? meta.error;

    return (
        <>
            <Flash flash={flash} onClose={() => setFlash(null)} />

            <Card title="Thư viện bài tập" actions={<Button size="sm" onClick={() => setEditing(null)}>Thêm bài tập</Button>}>
                <Row className="g-2 mb-3">
                    <Col md={8}>
                        <SearchForm label="Tìm bài tập" placeholder="Tên bài tập hoặc nhóm cơ" onSearch={(value) => list.filter('search', value)} />
                    </Col>
                    <Col md={4}>
                        <FilterSelect label="Lọc theo trạng thái" allLabel="Mọi trạng thái" value={list.filters.status} options={meta.data?.catalog_statuses} onChange={(value) => list.filter('status', value)} />
                    </Col>
                </Row>

                {error && <ErrorState message={error} onRetry={() => { list.reload(); meta.reload(); }} />}
                {!error && !list.data && <LoadingState />}
                {!error && list.data && (
                    <>
                        <DataTable
                            headers={['Bài tập', 'Nhóm cơ', 'Mô tả', 'Trạng thái', 'Thao tác']}
                            rows={list.data.data}
                            emptyMessage="Không có bài tập phù hợp."
                            renderRow={(exercise) => (
                                <tr key={exercise.id}>
                                    <td className="text-nowrap">{exercise.name}</td>
                                    <td className="text-nowrap">{exercise.muscle_group ?? '—'}</td>
                                    <td className="fc-pre-line">{exercise.description ?? '—'}</td>
                                    <td><StatusBadge status={exercise.status} /></td>
                                    <td className="text-end text-nowrap">
                                        {(exercise.instructions || exercise.video_id) && (
                                            <Button size="sm" variant="outline-secondary" className="me-2" onClick={() => setGuide(exercise)} aria-label={`Cách tập ${exercise.name}`}>Cách tập</Button>
                                        )}
                                        <Button size="sm" variant="outline-secondary" onClick={() => setEditing(exercise)} aria-label={`Sửa ${exercise.name}`}>Sửa</Button>
                                    </td>
                                </tr>
                            )}
                        />
                        <Pager meta={list.data.meta} noun="bài tập" onPage={list.goTo} />
                    </>
                )}
            </Card>

            {editing !== undefined && <ExerciseModal exercise={editing} statuses={meta.data?.catalog_statuses} onSaved={saved} onClose={() => setEditing(undefined)} />}
            {guide && <ExerciseGuideModal exercise={guide} onClose={() => setGuide(null)} />}
        </>
    );
}

function ExerciseModal({ exercise, statuses = [], onSaved, onClose }) {
    const initial = {
        name: exercise?.name ?? '',
        muscle_group: exercise?.muscle_group ?? '',
        description: exercise?.description ?? '',
        instructions: exercise?.instructions ?? '',
        video_url: exercise?.video_url ?? '',
        ...(exercise ? { status: exercise.status.value } : {}),
    };

    const submit = async (values) => {
        const { data } = exercise
            ? await http.put(`/api/staff/exercises/${exercise.id}`, values)
            : await http.post('/api/staff/exercises', values);
        onSaved(data.data);
    };

    return (
        <FormModal size="lg" title={exercise ? 'Sửa bài tập' : 'Thêm bài tập'} initial={initial} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    {exercise && <p className="small text-secondary">Ngừng áp dụng không ảnh hưởng các kế hoạch đã có bài tập này; bài tập chỉ không còn được chọn khi lập kế hoạch mới.</p>}
                    <FormField name="name" label="Tên bài tập" value={values.name} onChange={change} error={errors.name} maxLength={255} />
                    <FormField name="muscle_group" label="Nhóm cơ (không bắt buộc)" value={values.muscle_group} onChange={change} error={errors.muscle_group} maxLength={50} />
                    <FormField as="textarea" rows={3} name="description" label="Mô tả (không bắt buộc)" value={values.description} onChange={change} error={errors.description} maxLength={1000} />
                    <FormField as="textarea" rows={10} name="instructions" label="Hướng dẫn cách tập (không bắt buộc)" value={values.instructions} onChange={change} error={errors.instructions} maxLength={5000} />
                    <FormField type="url" name="video_url" label="Link video YouTube (không bắt buộc)" value={values.video_url} onChange={change} error={errors.video_url} maxLength={255} />
                    {exercise && (
                        <FormField as="select" name="status" label="Trạng thái" value={values.status} onChange={change} error={errors.status}>
                            {statuses.map((status) => <option key={status.value} value={status.value}>{status.label}</option>)}
                        </FormField>
                    )}
                </>
            )}
        </FormModal>
    );
}
