import { useState } from 'react';
import { Button, Modal } from 'react-bootstrap';
import SubmitButton from './SubmitButton';

export default function ConfirmModal({ show, title, children, confirmLabel = 'Xác nhận', onConfirm, onClose }) {
    const [loading, setLoading] = useState(false);

    const submit = async (event) => {
        event.preventDefault();
        setLoading(true);

        try {
            await onConfirm();
        } finally {
            setLoading(false);
        }
    };

    return (
        <Modal show={show} onHide={loading ? undefined : onClose} centered>
            <Modal.Header closeButton closeLabel="Đóng">
                <Modal.Title as="h2" className="h5">{title}</Modal.Title>
            </Modal.Header>
            <Modal.Body>{children}</Modal.Body>
            <Modal.Footer>
                <Button variant="outline-secondary" onClick={onClose} disabled={loading}>Hủy bỏ</Button>
                <form onSubmit={submit}>
                    <SubmitButton loading={loading}>{confirmLabel}</SubmitButton>
                </form>
            </Modal.Footer>
        </Modal>
    );
}
