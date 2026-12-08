import { http } from '../../api/client';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import { ErrorState } from '../../components/States';
import useFetch from '../../hooks/useFetch';

const WITH_SESSIONS = ['pt', 'combo'];

/** Thêm (plan = null) hoặc sửa gói tập. Chỉ mount khi đang mở. */
export default function PlanFormModal({ plan, categories = [], onSaved, onClose }) {
    const classes = useFetch('/api/admin/gym-classes/options');
    const initial = {
        code: plan?.code ?? '',
        name: plan?.name ?? '',
        category: plan?.category.value ?? 'gym',
        duration_days: String(plan?.duration_days ?? ''),
        pt_sessions: String(plan?.pt_sessions ?? ''),
        gym_class_id: String(plan?.gym_class?.id ?? ''),
        price: plan ? plan.price.replace(/\.00$/, '') : '',
        benefits: plan?.benefits ?? '',
        description: plan?.description ?? '',
    };

    const submit = async (values) => {
        // Trường không thuộc loại gói đang chọn được gửi rỗng.
        const body = {
            ...values,
            pt_sessions: WITH_SESSIONS.includes(values.category) ? values.pt_sessions : '',
            gym_class_id: values.category === 'class' ? values.gym_class_id : '',
        };
        const { data } = plan
            ? await http.put(`/api/admin/membership-plans/${plan.id}`, body)
            : await http.post('/api/admin/membership-plans', body);
        onSaved(data.data);
    };

    return (
        <FormModal title={plan ? 'Sửa gói tập' : 'Thêm gói tập'} initial={initial} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    {plan && <p className="small text-secondary">Thay đổi giá, thời hạn hoặc số buổi không ảnh hưởng đến các đăng ký đã có.</p>}
                    <FormField name="code" label="Mã gói (chữ in hoa và số, không bắt buộc)" value={values.code} onChange={change} error={errors.code} maxLength={20} />
                    <FormField name="name" label="Tên gói" value={values.name} onChange={change} error={errors.name} />
                    <FormField as="select" name="category" label="Loại gói" value={values.category} onChange={change} error={errors.category}>
                        {categories.map((category) => <option key={category.value} value={category.value}>{category.label}</option>)}
                    </FormField>
                    {values.category === 'class' && (
                        <>
                            {classes.error && <ErrorState message={classes.error} onRetry={classes.reload} />}
                            <FormField as="select" name="gym_class_id" label="Bộ môn" value={values.gym_class_id} onChange={change} error={errors.gym_class_id}>
                                <option value="">Chọn bộ môn</option>
                                {classes.data?.data.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                            </FormField>
                        </>
                    )}
                    <FormField type="number" min="1" name="duration_days" label="Thời hạn (ngày)" value={values.duration_days} onChange={change} error={errors.duration_days} />
                    {WITH_SESSIONS.includes(values.category) && (
                        <FormField type="number" min="1" name="pt_sessions" label="Số buổi PT" value={values.pt_sessions} onChange={change} error={errors.pt_sessions} />
                    )}
                    <FormField type="number" min="0" step="any" name="price" label="Giá (VND)" value={values.price} onChange={change} error={errors.price} />
                    <FormField as="textarea" rows={3} name="benefits" label="Quyền lợi" value={values.benefits} onChange={change} error={errors.benefits} />
                    <FormField as="textarea" rows={2} name="description" label="Mô tả" value={values.description} onChange={change} error={errors.description} />
                </>
            )}
        </FormModal>
    );
}
