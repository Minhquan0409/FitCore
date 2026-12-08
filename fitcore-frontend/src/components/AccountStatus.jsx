import { Button } from 'react-bootstrap';
import { http, parseError } from '../api/client';
import ConfirmModal from './ConfirmModal';

export function StatusButton({ status, email, onClick, className }) {
    const active = status.value === 'active';
    const label = active ? 'Khóa' : 'Mở khóa';

    return (
        <Button size="sm" className={className} variant={active ? 'outline-danger' : 'outline-success'} onClick={onClick} aria-label={`${label} ${email}`}>
            {label}
        </Button>
    );
}

/**
 * Xác nhận khóa hoặc mở khóa. Dùng chung cho tài khoản, hội viên và huấn luyện viên.
 * target: { user_id, email, status } hoặc null khi đóng.
 */
export function StatusModal({ target, note, onDone, onClose }) {
    const locking = target?.status.value === 'active';

    const confirm = async () => {
        try {
            await http.patch(`/api/admin/users/${target.user_id}/status`, { status: locking ? 'inactive' : 'active' });
            await onDone({ variant: 'success', message: `Đã ${locking ? 'khóa' : 'mở khóa'} ${target.email}.` });
        } catch (error) {
            const { message, fields } = parseError(error);
            await onDone({ variant: 'danger', message: fields.status ?? message });
        }
    };

    return (
        <ConfirmModal show={target !== null} title={locking ? 'Khóa tài khoản' : 'Mở khóa tài khoản'} onConfirm={confirm} onClose={onClose}>
            {locking
                ? `Tài khoản ${target?.email} sẽ bị đăng xuất và không đăng nhập được nữa. Dữ liệu vẫn được giữ.`
                : `Tài khoản ${target?.email} sẽ đăng nhập lại được.`}
            {locking && note && <p className="mt-2 mb-0">{note}</p>}
        </ConfirmModal>
    );
}
