import FormField from './FormField';

export const accountValues = (record) => ({
    name: record?.name ?? '',
    email: record?.email ?? '',
    phone: record?.phone ?? '',
    password: '',
    password_confirmation: '',
});

/** Khi sửa, để trống mật khẩu nghĩa là giữ nguyên. */
export function accountPayload(values, editing) {
    const { password, password_confirmation: confirmation, ...rest } = values;

    return editing && !password && !confirmation ? rest : values;
}

export default function AccountFields({ values, change, errors, editing, withPassword = true }) {
    return (
        <>
            <FormField name="name" label="Họ tên" value={values.name} onChange={change} error={errors.name} />
            <FormField type="email" name="email" label="Email" autoComplete="off" value={values.email} onChange={change} error={errors.email} />
            <FormField type="tel" name="phone" label="Số điện thoại" value={values.phone} onChange={change} error={errors.phone} />
            {withPassword && (
                <>
                    <FormField type="password" name="password" label={editing ? 'Mật khẩu mới (để trống nếu không đổi)' : 'Mật khẩu'} autoComplete="new-password" value={values.password} onChange={change} error={errors.password} />
                    <FormField type="password" name="password_confirmation" label="Nhập lại mật khẩu" autoComplete="new-password" value={values.password_confirmation} onChange={change} />
                </>
            )}
        </>
    );
}
