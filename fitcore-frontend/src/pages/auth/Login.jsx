import { useState } from 'react';
import { Alert } from 'react-bootstrap';
import { Link } from 'react-router';
import { parseError } from '../../api/client';
import { useAuth } from '../../auth/AuthContext';
import AuthCard from '../../components/AuthCard';
import FormField from '../../components/FormField';
import SubmitButton from '../../components/SubmitButton';

export default function Login() {
    const { login, expired } = useAuth();
    const [form, setForm] = useState({ email: '', password: '' });
    const [errors, setErrors] = useState({});
    const [failure, setFailure] = useState(null);
    const [loading, setLoading] = useState(false);

    const change = (event) => setForm({ ...form, [event.target.name]: event.target.value });

    const submit = async (event) => {
        event.preventDefault();
        setLoading(true);
        setErrors({});
        setFailure(null);

        try {
            // Thành công thì GuestOnly tự chuyển trang.
            await login(form);
        } catch (error) {
            const { message, fields } = parseError(error);
            setErrors(fields);
            setFailure(Object.keys(fields).length ? null : message);
            setLoading(false);
        }
    };

    return (
        <AuthCard title="Đăng nhập">
            {expired && <Alert variant="warning">Phiên đăng nhập đã kết thúc, vui lòng đăng nhập lại.</Alert>}
            {failure && <Alert variant="danger">{failure}</Alert>}

            <form onSubmit={submit} noValidate>
                <FormField type="email" name="email" label="Email" autoComplete="username" value={form.email} onChange={change} error={errors.email} />
                <FormField type="password" name="password" label="Mật khẩu" autoComplete="current-password" value={form.password} onChange={change} error={errors.password} />
                <SubmitButton loading={loading} className="w-100">Đăng nhập</SubmitButton>
            </form>
            <p className="text-center mt-3 mb-0">
                <Link to="/forgot-password">Quên mật khẩu?</Link>
            </p>
            <p className="text-center mt-2 mb-0">
                Chưa có tài khoản? <Link to="/register">Đăng ký</Link>
            </p>
        </AuthCard>
    );
}
