import { Badge } from 'react-bootstrap';

/** Nhận { label, color } do API trả về, để nhãn chỉ được định nghĩa ở backend. */
export default function StatusBadge({ status }) {
    const dark = ['warning', 'info', 'light'].includes(status.color);

    return <Badge bg={status.color} text={dark ? 'dark' : undefined}>{status.label}</Badge>;
}
