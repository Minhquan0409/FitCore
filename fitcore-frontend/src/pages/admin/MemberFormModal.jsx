import { http } from '../../api/client';
import AccountFields, { accountPayload, accountValues } from '../../components/AccountFields';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';

/** Thêm (member = null) hoặc sửa hội viên. Chỉ mount khi đang mở. */
export default function MemberFormModal({ member, genders = [], onSaved, onClose }) {
    const initial = {
        ...accountValues(member),
        gender: member?.gender?.value ?? '',
        date_of_birth: member?.date_of_birth ?? '',
        address: member?.address ?? '',
        emergency_contact: member?.emergency_contact ?? '',
        joined_at: member?.joined_at ?? '',
    };

    const submit = async (values) => {
        const payload = accountPayload(values, Boolean(member));
        const { data } = member
            ? await http.put(`/api/admin/members/${member.id}`, payload)
            : await http.post('/api/admin/members', payload);
        onSaved(data.data);
    };

    return (
        <FormModal title={member ? 'Sửa hội viên' : 'Thêm hội viên'} initial={initial} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    <AccountFields values={values} change={change} errors={errors} editing={Boolean(member)} />
                    <FormField as="select" name="gender" label="Giới tính" value={values.gender} onChange={change} error={errors.gender}>
                        <option value="">Chưa xác định</option>
                        {genders.map((gender) => <option key={gender.value} value={gender.value}>{gender.label}</option>)}
                    </FormField>
                    <FormField type="date" name="date_of_birth" label="Ngày sinh" value={values.date_of_birth} onChange={change} error={errors.date_of_birth} />
                    <FormField name="address" label="Địa chỉ" value={values.address} onChange={change} error={errors.address} />
                    <FormField name="emergency_contact" label="Liên hệ khẩn cấp" value={values.emergency_contact} onChange={change} error={errors.emergency_contact} />
                    <FormField type="date" name="joined_at" label={member ? 'Ngày tham gia' : 'Ngày tham gia (để trống là hôm nay)'} value={values.joined_at} onChange={change} error={errors.joined_at} />
                </>
            )}
        </FormModal>
    );
}
