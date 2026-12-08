import { http } from '../../api/client';
import AccountFields, { accountPayload, accountValues } from '../../components/AccountFields';
import FormModal from '../../components/FormModal';

/** Thêm quản trị viên (account = null) hoặc sửa một tài khoản. Chỉ mount khi đang mở. */
export default function AccountFormModal({ account, isSelf, onSaved, onClose }) {
    const submit = async (values) => {
        const payload = accountPayload(values, Boolean(account));
        const { data } = account
            ? await http.put(`/api/admin/users/${account.id}`, payload)
            : await http.post('/api/admin/users', payload);
        onSaved(data.data);
    };

    return (
        <FormModal title={account ? 'Sửa tài khoản' : 'Thêm quản trị viên'} initial={accountValues(account)} onSubmit={submit} onClose={onClose}>
            {(form) => <AccountFields {...form} editing={Boolean(account)} withPassword={!isSelf} />}
        </FormModal>
    );
}
