import { Alert, Spinner } from 'react-bootstrap';

export function EmptyState({ message = 'Chưa có dữ liệu.', icon = 'inbox' }) {
    return (
        <div className="text-center text-secondary py-4">
            <i className={`bi bi-${icon} fs-1 d-block mb-2`} aria-hidden="true" />
            <p className="mb-0">{message}</p>
        </div>
    );
}

export function LoadingState({ message = 'Đang tải dữ liệu…' }) {
    return (
        <div className="text-center text-secondary py-4" role="status">
            <Spinner animation="border" size="sm" className="me-2" aria-hidden="true" />
            {message}
        </div>
    );
}

export function ErrorState({ message, onRetry }) {
    return (
        <Alert variant="danger" className="d-flex justify-content-between align-items-center gap-3 mb-0">
            <span>{message}</span>
            {onRetry && (
                <button type="button" className="btn btn-sm btn-outline-danger" onClick={onRetry}>
                    Thử lại
                </button>
            )}
        </Alert>
    );
}
