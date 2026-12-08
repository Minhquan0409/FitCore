import { useState } from 'react';
import { Alert, Col, Row } from 'react-bootstrap';
import { http, parseError } from '../api/client';
import { useAuth } from '../auth/AuthContext';
import Card from '../components/Card';
import FormField from '../components/FormField';
import SubmitButton from '../components/SubmitButton';

const emptyPasswords = { current_password: '', password: '', password_confirmation: '' };

/** Gửi một biểu mẫu và giữ trạng thái tải, thông báo, lỗi theo trường. */
function useSubmit(action) {
    const [state, setState] = useState({ loading: false, flash: null, errors: {} });

    const submit = async (event) => {
        event.preventDefault();
        setState({ loading: true, flash: null, errors: {} });

        try {
            const message = await action();
            setState({ loading: false, flash: { variant: 'success', message }, errors: {} });
        } catch (error) {
            const { message, fields } = parseError(error);
            setState({ loading: false, flash: { variant: 'danger', message }, errors: fields });
        }
    };

    return { ...state, submit };
}

export default function Profile() {
    const { user, setUser } = useAuth();
    const [info, setInfo] = useState({ name: user.name, phone: user.phone ?? '' });
    const [passwords, setPasswords] = useState(emptyPasswords);

    const saveInfo = useSubmit(async () => {
        const { data } = await http.put('/api/profile', info);
        setUser(data.data);

        return 'Đã cập nhật hồ sơ.';
    });

    const savePassword = useSubmit(async () => {
        const { data } = await http.put('/api/profile/password', passwords);
        setPasswords(emptyPasswords);

        return data.message;
    });

    const changeInfo = (event) => setInfo({ ...info, [event.target.name]: event.target.value });
    const changePassword = (event) => setPasswords({ ...passwords, [event.target.name]: event.target.value });

    return (
        <Row>
            <Col lg={6}>
                <Card title="Thông tin cá nhân">
                    {saveInfo.flash && <Alert variant={saveInfo.flash.variant}>{saveInfo.flash.message}</Alert>}
                    <form onSubmit={saveInfo.submit} noValidate>
                        <FormField name="email" label="Email (liên hệ quản trị viên để đổi)" value={user.email} readOnly disabled />
                        <FormField name="name" label="Họ tên" autoComplete="name" value={info.name} onChange={changeInfo} error={saveInfo.errors.name} />
                        <FormField type="tel" name="phone" label="Số điện thoại" autoComplete="tel" value={info.phone} onChange={changeInfo} error={saveInfo.errors.phone} />
                        <SubmitButton loading={saveInfo.loading}>Lưu thông tin</SubmitButton>
                    </form>
                </Card>
            </Col>
            <Col lg={6}>
                <Card title="Đổi mật khẩu">
                    {savePassword.flash && <Alert variant={savePassword.flash.variant}>{savePassword.flash.message}</Alert>}
                    <form onSubmit={savePassword.submit} noValidate>
                        <FormField type="password" name="current_password" label="Mật khẩu hiện tại" autoComplete="current-password" value={passwords.current_password} onChange={changePassword} error={savePassword.errors.current_password} />
                        <FormField type="password" name="password" label="Mật khẩu mới" autoComplete="new-password" value={passwords.password} onChange={changePassword} error={savePassword.errors.password} />
                        <FormField type="password" name="password_confirmation" label="Nhập lại mật khẩu mới" autoComplete="new-password" value={passwords.password_confirmation} onChange={changePassword} />
                        <SubmitButton loading={savePassword.loading}>Đổi mật khẩu</SubmitButton>
                    </form>
                </Card>
            </Col>
        </Row>
    );
}
