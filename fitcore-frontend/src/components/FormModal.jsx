import { useState } from 'react';
import { Alert, Button, Modal } from 'react-bootstrap';
import { parseError } from '../api/client';
import SubmitButton from './SubmitButton';

/**
 * Hộp thoại biểu mẫu: giữ giá trị, trạng thái gửi và lỗi theo trường. Chỉ mount khi đang mở;
 * nơi gọi đóng hộp thoại khi onSubmit thành công.
 */
export default function FormModal({ title, initial, submitLabel = 'Lưu', size, onSubmit, onClose, children }) {
    const [values, setValues] = useState(initial);
    const [errors, setErrors] = useState({});
    const [failure, setFailure] = useState(null);
    const [loading, setLoading] = useState(false);

    const change = (event) => {
        const { name, value } = event.target;
        setValues((current) => ({ ...current, [name]: value }));
    };

    const submit = async (event) => {
        event.preventDefault();
        setLoading(true);
        setErrors({});
        setFailure(null);

        try {
            await onSubmit(values);
        } catch (error) {
            const { message, fields } = parseError(error);
            setErrors(fields);
            setFailure(message);
            setLoading(false);
        }
    };

    return (
        <Modal show onHide={loading ? undefined : onClose} centered size={size}>
            <form onSubmit={submit} noValidate>
                <Modal.Header closeButton closeLabel="Đóng">
                    <Modal.Title as="h2" className="h5">{title}</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {failure && <Alert variant="danger">{failure}</Alert>}
                    {children({ values, change, errors, setValues })}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="outline-secondary" onClick={onClose} disabled={loading}>Hủy bỏ</Button>
                    <SubmitButton loading={loading}>{submitLabel}</SubmitButton>
                </Modal.Footer>
            </form>
        </Modal>
    );
}
