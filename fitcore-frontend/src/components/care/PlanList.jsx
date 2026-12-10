import { useState } from 'react';
import { Button } from 'react-bootstrap';
import { http, parseError } from '../../api/client';
import usePagedList from '../../hooks/usePagedList';
import { formatDate } from '../../lib/format';
import Card from '../Card';
import ConfirmModal from '../ConfirmModal';
import Flash from '../Flash';
import Pager from '../Pager';
import { EmptyState, ErrorState, LoadingState } from '../States';
import StatusBadge from '../StatusBadge';
import PlanEditor from './PlanEditor';

const ACTIONS = {
    active: { label: 'Áp dụng', variant: 'outline-success', note: 'Kế hoạch trở thành kế hoạch đang áp dụng của hội viên. Mỗi hội viên chỉ có một kế hoạch đang áp dụng mỗi loại.' },
    archived: { label: 'Lưu trữ', variant: 'outline-danger', note: 'Kế hoạch lưu trữ chỉ để xem, không thể sửa hoặc áp dụng lại.' },
};

/**
 * Danh sách kế hoạch của một hội viên cùng thao tác tạo, sửa, áp dụng, lưu trữ. `kind` là workoutKind hoặc
 * nutritionKind. `readOnly` (hội viên xem kế hoạch của mình) chỉ hiển thị, lấy dữ liệu từ `url`; riêng bài tập
 * được hội viên đánh dấu đã tập khi kế hoạch đang áp dụng.
 */
export default function PlanList({ kind, memberId, url, canCreate, readOnly = false }) {
    const list = usePagedList(url ?? kind.listUrl(memberId), {});
    const [flash, setFlash] = useState(null);
    // undefined: đóng; null: tạo mới; object: đang sửa.
    const [editing, setEditing] = useState(undefined);
    const [changing, setChanging] = useState(null);

    const saved = (plan) => {
        const isNew = editing === null;
        setEditing(undefined);
        setFlash({ variant: 'success', message: isNew ? `Đã tạo "${plan.title}" ở trạng thái bản nháp.` : `Đã cập nhật "${plan.title}".` });
        list.reload();
    };

    const changeStatus = async () => {
        const { plan, target } = changing;

        try {
            await http.patch(kind.statusUrl(plan), { status: target.value });
            setFlash({ variant: 'success', message: `"${plan.title}": ${target.label.toLowerCase()}.` });
        } catch (error) {
            const { message, fields } = parseError(error);
            setFlash({ variant: 'danger', message: fields.status ?? message });
        }

        setChanging(null);
        await list.reload();
    };

    const toggle = async (item, completed) => {
        try {
            await http.patch(kind.completionUrl(item), { completed });
        } catch (error) {
            const { message, fields } = parseError(error);
            setFlash({ variant: 'danger', message: fields.completed ?? message });
        }

        await list.reload();
    };

    const action = changing && ACTIONS[changing.target.value];

    return (
        <Card title={kind.title} actions={!readOnly && canCreate && <Button size="sm" onClick={() => setEditing(null)}>Tạo {kind.noun}</Button>}>
            <Flash flash={flash} onClose={() => setFlash(null)} />
            {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
            {!list.error && !list.data && <LoadingState />}
            {!list.error && list.data && (
                <>
                    {list.data.data.length === 0 && <EmptyState message={kind.emptyMessage} />}
                    {list.data.data.map((plan) => (
                        <section key={plan.id} className="border rounded p-3 mb-3" aria-label={plan.title}>
                            <div className="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <h3 className="h6 mb-1">{plan.title} <StatusBadge status={plan.status} /></h3>
                                    <p className="small text-secondary mb-0">
                                        {formatDate(plan.start_date)} – {plan.end_date ? formatDate(plan.end_date) : 'không giới hạn'}
                                        {plan.goal && <> · Mục tiêu: {plan.goal}</>}
                                    </p>
                                    {(plan.created_by || plan.trainer_name) && (
                                        <p className="small text-secondary mb-0">
                                            {plan.created_by && <>Lập bởi {plan.created_by}</>}
                                            {plan.trainer_name && plan.trainer_name !== plan.created_by && <>{plan.created_by && ' · '}HLV {plan.trainer_name}</>}
                                        </p>
                                    )}
                                </div>
                                {!readOnly && (
                                    <div className="text-nowrap">
                                        {plan.editable && <Button size="sm" variant="outline-secondary" onClick={() => setEditing(plan)} aria-label={`Sửa ${plan.title}`}>Sửa</Button>}
                                        {plan.next_statuses.map((target) => (
                                            <Button key={target.value} size="sm" className="ms-2" variant={ACTIONS[target.value].variant} onClick={() => setChanging({ plan, target })} aria-label={`${ACTIONS[target.value].label} ${plan.title}`}>
                                                {ACTIONS[target.value].label}
                                            </Button>
                                        ))}
                                    </div>
                                )}
                            </div>
                            <kind.Body plan={plan} onToggle={readOnly && kind.completionUrl && plan.status.value === 'active' ? toggle : undefined} />
                        </section>
                    ))}
                    {list.data.meta.total > 0 && <Pager meta={list.data.meta} noun="kế hoạch" onPage={list.goTo} />}
                </>
            )}

            {!readOnly && editing !== undefined && <PlanEditor kind={kind} memberId={memberId} plan={editing} onSaved={saved} onClose={() => setEditing(undefined)} />}

            <ConfirmModal show={changing !== null} title={`${action?.label ?? ''} ${kind.noun}`} confirmLabel={action?.label} onConfirm={changeStatus} onClose={() => setChanging(null)}>
                <strong>{changing?.plan.title}</strong>
                <p className="mb-0">{action?.note}</p>
            </ConfirmModal>
        </Card>
    );
}
