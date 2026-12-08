import { useState } from 'react';
import { Alert } from 'react-bootstrap';
import { Link } from 'react-router';
import { parseError } from '../../api/client';
import { useAuth } from '../../auth/AuthContext';
import AccountFields, { accountValues } from '../../components/AccountFields';
import AuthCard from '../../components/AuthCard';
import SubmitButton from '../../components/SubmitButton';

export default function Register() {
    const { register } = useAuth();
    const [form, setForm] = useState(accountValues);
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
            await register(form);
        } catch (error) {
            const { message, fields } = parseError(error);
            setErrors(fields);
            setFailure(Object.keys(fields).length ? null : message);
            setLoading(false);
        }
    };

    return (
        <AuthCard title="Đăng ký tài khoản">
            <p className="small text-secondary">Dành cho hội viên. Số điện thoại không bắt buộc; gói tập được đăng ký tại phòng tập.</p>
            {failure && <Alert variant="danger">{failure}</Alert>}

            <form onSubmit={submit} noValidate>
                <AccountFields values={form} change={change} errors={errors} />
                <SubmitButton loading={loading} className="w-100">Đăng ký</SubmitButton>
            </form>
            <p className="text-center mt-3 mb-0">
                Đã có tài khoản? <Link to="/login">Đăng nhập</Link>
            </p>
        </AuthCard>
    );
}
