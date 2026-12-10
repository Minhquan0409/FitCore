import { Col } from 'react-bootstrap';
import { Link } from 'react-router';

/** Thẻ số liệu của Dashboard; có `to` thì cả thẻ là liên kết tới danh sách chi tiết. */
export default function StatTile({ label, value, note, to }) {
    return (
        <Col sm={6} xl>
            <section className="card h-100">
                <div className="card-body">
                    <h2 className="h6 text-secondary fw-normal">{label}</h2>
                    <p className="fc-stat-value mb-1">{value}</p>
                    <p className="small text-secondary mb-0">{note}</p>
                    {to && <Link to={to} className="stretched-link small" aria-label={`Xem danh sách: ${label}`}>Xem danh sách</Link>}
                </div>
            </section>
        </Col>
    );
}
