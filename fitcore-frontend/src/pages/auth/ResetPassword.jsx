import { useState } from 'react';
import { Alert } from 'react-bootstrap';
import { Link, useSearchParams } from 'react-router';
import { http, parseError } from '../../api/client';
import { useAuth } from '../../auth/AuthContext';
import AuthCard from '../../components/AuthCard';
import FormField from '../../components/FormField';
import SubmitButton from '../../components/SubmitButton';

export default function ResetPassword() {
    const [params] = useSearchParams();
    const { refresh } = useAuth();
    const token = params.get('token');
    const email = params.get('email');
    const [form, setForm] = useState({ password: '', password_confirmation: '' });
    const [errors, setErrors] = useState({});
    const [failure, setFailure] = useState(null);
    const [success, setSuccess] = useState(null);
    const [loading, setLoading] = useState(false);

    const change = (event) => setForm({ ...form, [event.target.name]: event.target.value });

    const submit = async (event) => {
        event.preventDefault();
        setLoading(true);
        setErrors({});
        setFailure(null);

        try {
            const { data } = await http.post('/api/auth/reset-password', { token, email, ...form });
            setSuccess(data.message);
            // Phiên cũ của tài khoản này đã bị thu hồi.
            await refresh();
        } catch (error) {
            const { message, fields } = parseError(error);
            setErrors(fields);
            // Lỗi email/token không có ô nhập tương ứng nên hiện ở đầu biểu mẫu.
            setFailure(fields.email ?? fields.token ?? (fields.password ? null : message));
        } finally {
            setLoading(false);
        }
    };

    let content;

    if (!token || !email) {
        content = <Alert variant="danger">Liên kết đặt lại mật khẩu không đầy đủ.</Alert>;
    } else if (success) {
        content = <Alert variant="success">{success}</Alert>;
    } else {
        content = (
            <>
                <p className="text-secondary">Tài khoản: {email}</p>
                {failure && <Alert variant="danger">{failure}</Alert>}
                <form onSubmit={submit} noValidate>
                    <FormField type="password" name="password" label="Mật khẩu mới" autoComplete="new-password" value={form.password} onChange={change} error={errors.password} />
                    <FormField type="password" name="password_confirmation" label="Nhập lại mật khẩu mới" autoComplete="new-password" value={form.password_confirmation} onChange={change} />
                    <SubmitButton loading={loading} className="w-100">Đặt lại mật khẩu</SubmitButton>
                </form>
            </>
        );
    }

    return (
        <AuthCard title="Đặt lại mật khẩu">
            {content}
            <p className="text-center mt-3 mb-0">
                <Link to="/login">Đến trang đăng nhập</Link>
                {(!token || !email || failure) && <> · <Link to="/forgot-password">Yêu cầu liên kết mới</Link></>}
            </p>
        </AuthCard>
    );
}
