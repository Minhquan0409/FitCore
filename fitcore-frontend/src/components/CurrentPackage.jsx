import { Alert } from 'react-bootstrap';
import { formatDate, formatPeriod } from '../lib/format';

/** Tóm tắt từ summary của API; actions là nút kèm theo khi đang tạm ngưng. */
export default function CurrentPackage({ summary, actions }) {
    const { active, suspended } = summary;

    if (suspended) {
        return (
            <Alert variant="warning" className="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><strong>{suspended.plan_name}</strong> đang tạm ngưng từ {formatDate(suspended.suspension.since)}.</span>
                {actions}
            </Alert>
        );
    }

    if (active.length === 0) {
        return <p className="text-secondary">Không có gói tập đang hiệu lực.</p>;
    }

    return (
        <>
            {active.map((item) => (
                <p key={item.id} className="mb-2">
                    Gói đang hiệu lực: <strong>{item.plan_name}</strong>, {formatPeriod(item.start_date, item.end_date)}
                </p>
            ))}
        </>
    );
}
