import { useCallback, useEffect, useState } from 'react';
import { Alert, Button, Col, Row } from 'react-bootstrap';
import { http, parseError } from '../api/client';
import Card from '../components/Card';
import ConfirmModal from '../components/ConfirmModal';
import DataTable from '../components/DataTable';
import FormField from '../components/FormField';
import { ErrorState, LoadingState } from '../components/States';
import StatusBadge from '../components/StatusBadge';
import SubmitButton from '../components/SubmitButton';

const emptyForm = { name: '', method: '', note: '' };

export default function UiLibrary() {
    const [meta, setMeta] = useState(null);
    const [loadError, setLoadError] = useState(null);
    const [form, setForm] = useState(emptyForm);
    const [errors, setErrors] = useState({});
    const [flash, setFlash] = useState(null);
    const [saving, setSaving] = useState(false);
    const [confirming, setConfirming] = useState(false);

    const load = useCallback(async () => {
        setLoadError(null);

        try {
            const { data } = await http.get('/api/meta');
            setMeta(data);
        } catch (error) {
            setLoadError(parseError(error).message);
        }
    }, []);

    useEffect(() => {
        load();
    }, [load]);

    const send = async (url, payload) => {
        setFlash(null);
        setErrors({});

        try {
            const { data } = await http.post(url, payload);
            setFlash({ variant: 'success', message: data.message });
        } catch (error) {
            const { message, fields } = parseError(error);
            setErrors(fields);
            setFlash({ variant: 'danger', message });
        }
    };

    const submit = async (event) => {
        event.preventDefault();
        setSaving(true);
        await send('/api/ui/validate', form);
        setSaving(false);
    };

    const confirm = async () => {
        await send('/api/ui/confirm');
        setConfirming(false);
    };

    const change = (event) => setForm({ ...form, [event.target.name]: event.target.value });

    return (
        <>
            <p className="text-secondary">Trang kiểm tra component và kết nối API, chỉ có khi phát triển.</p>

            {flash && (
                <Alert variant={flash.variant} dismissible onClose={() => setFlash(null)} closeLabel="Đóng">
                    {flash.message}
                </Alert>
            )}

            <Row>
                <Col lg={6}>
                    <Card title="Biểu mẫu">
                        <form onSubmit={submit} noValidate>
                            <FormField name="name" label="Họ tên" value={form.name} onChange={change} error={errors.name} />
                            <FormField as="select" name="method" label="Phương thức" value={form.method} onChange={change} error={errors.method}>
                                <option value="">Chọn phương thức</option>
                                {meta?.payment_methods.map((method) => (
                                    <option key={method.value} value={method.value}>{method.label}</option>
                                ))}
                            </FormField>
                            <FormField as="textarea" rows={3} name="note" label="Ghi chú" value={form.note} onChange={change} error={errors.note} />
                            <SubmitButton loading={saving}>Kiểm tra dữ liệu</SubmitButton>{' '}
                            <Button variant="outline-secondary" onClick={() => setConfirming(true)}>
                                Mở hộp thoại xác nhận
                            </Button>
                        </form>
                    </Card>
                </Col>
                <Col lg={6}>
                    <Card title="Trạng thái thanh toán (từ API)">
                        {loadError && <ErrorState message={loadError} onRetry={load} />}
                        {!loadError && !meta && <LoadingState />}
                        {!loadError && meta && (
                            <DataTable
                                headers={['Giá trị', 'Nhãn']}
                                rows={meta.payment_statuses}
                                renderRow={(status) => (
                                    <tr key={status.value}>
                                        <td><code>{status.value}</code></td>
                                        <td><StatusBadge status={status} /></td>
                                    </tr>
                                )}
                            />
                        )}
                    </Card>
                    <Card title="Trạng thái trống">
                        <DataTable headers={[]} rows={[]} />
                    </Card>
                </Col>
            </Row>

            <ConfirmModal show={confirming} title="Xác nhận thao tác" onConfirm={confirm} onClose={() => setConfirming(false)}>
                Thao tác này chỉ dùng để kiểm tra hộp thoại và không ghi dữ liệu.
            </ConfirmModal>
        </>
    );
}
