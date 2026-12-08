import { useState } from 'react';
import { Alert } from 'react-bootstrap';
import { Link } from 'react-router';
import { http, parseError } from '../../api/client';
import AuthCard from '../../components/AuthCard';
import FormField from '../../components/FormField';
import SubmitButton from '../../components/SubmitButton';

export default function ForgotPassword() {
    const [email, setEmail] = useState('');
    const [errors, setErrors] = useState({});
    const [flash, setFlash] = useState(null);
    const [loading, setLoading] = useState(false);

    const submit = async (event) => {
        event.preventDefault();
        setLoading(true);
        setErrors({});
        setFlash(null);

        try {
            const { data } = await http.post('/api/auth/forgot-password', { email });
            setFlash({ variant: 'success', message: data.message });
        } catch (error) {
            const { message, fields } = parseError(error);
            setErrors(fields);
            setFlash(Object.keys(fields).length ? null : { variant: 'danger', message });
        } finally {
            setLoading(false);
        }
    };

    return (
        <AuthCard title="Quên mật khẩu">
            {flash && <Alert variant={flash.variant}>{flash.message}</Alert>}

            <form onSubmit={submit} noValidate>
                <FormField type="email" name="email" label="Email" autoComplete="username" value={email} onChange={(event) => setEmail(event.target.value)} error={errors.email} />
                <SubmitButton loading={loading} className="w-100">Gửi liên kết đặt lại</SubmitButton>
            </form>
            <p className="text-center mt-3 mb-0">
                <Link to="/login">Quay lại đăng nhập</Link>
            </p>
        </AuthCard>
    );
}
