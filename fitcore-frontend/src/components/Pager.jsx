import { Button } from 'react-bootstrap';

export default function Pager({ meta, noun, onPage }) {
    return (
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
            <span className="text-secondary small">
                Trang {meta.current_page}/{meta.last_page} · {meta.total} {noun}
            </span>
            <div className="d-flex gap-2">
                <Button size="sm" variant="outline-secondary" disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>
                    Trước
                </Button>
                <Button size="sm" variant="outline-secondary" disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>
                    Sau
                </Button>
            </div>
        </div>
    );
}
