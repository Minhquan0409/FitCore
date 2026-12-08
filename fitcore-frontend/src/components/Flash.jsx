import { Alert } from 'react-bootstrap';

export default function Flash({ flash, onClose }) {
    if (!flash) {
        return null;
    }

    return (
        <Alert variant={flash.variant} dismissible onClose={onClose} closeLabel="Đóng">
            {flash.message}
        </Alert>
    );
}
