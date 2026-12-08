import { http } from '../../api/client';
import AccountFields, { accountPayload, accountValues } from '../../components/AccountFields';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';

/** Thêm (trainer = null) hoặc sửa huấn luyện viên. Chỉ mount khi đang mở. */
export default function TrainerFormModal({ trainer, onSaved, onClose }) {
    const initial = {
        ...accountValues(trainer),
        specialization: trainer?.specialization ?? '',
        experience_years: String(trainer?.experience_years ?? ''),
        bio: trainer?.bio ?? '',
    };

    const submit = async (values) => {
        const payload = accountPayload(values, Boolean(trainer));
        const { data } = trainer
            ? await http.put(`/api/admin/trainers/${trainer.id}`, payload)
            : await http.post('/api/admin/trainers', payload);
        onSaved(data.data);
    };

    return (
        <FormModal title={trainer ? 'Sửa huấn luyện viên' : 'Thêm huấn luyện viên'} initial={initial} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    <AccountFields values={values} change={change} errors={errors} editing={Boolean(trainer)} />
                    <FormField name="specialization" label="Chuyên môn" value={values.specialization} onChange={change} error={errors.specialization} />
                    <FormField type="number" min="0" name="experience_years" label="Số năm kinh nghiệm" value={values.experience_years} onChange={change} error={errors.experience_years} />
                    <FormField as="textarea" rows={3} name="bio" label="Giới thiệu" value={values.bio} onChange={change} error={errors.bio} />
                </>
            )}
        </FormModal>
    );
}
