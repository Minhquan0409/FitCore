import { Button, Col, Row } from 'react-bootstrap';
import { Link } from 'react-router';
import Card from '../../components/Card';
import { EmptyState } from '../../components/States';
import { formatMoney, formatPlanContents } from '../../lib/format';

/** Các gói đang bán, nhóm theo loại; chọn gói thì sang trang thanh toán, chưa tạo đơn. */
export default function PlanShop({ plans, renewing, blockedReason }) {
    // Máy chủ đã sắp theo loại nên các nhóm giữ đúng thứ tự.
    const groups = Map.groupBy(plans, (plan) => plan.category.label);

    return (
        <Card title={renewing ? 'Gia hạn gói tập' : 'Mua gói tập'}>
            {blockedReason && <p className="text-secondary">{blockedReason}</p>}
            {plans.length === 0 && <EmptyState message="Hiện chưa có gói tập nào đang bán." />}
            {[...groups].map(([label, items]) => (
                <section key={label} className="mb-3" aria-label={`Gói ${label}`}>
                    <h3 className="h6 text-uppercase text-secondary">{label}</h3>
                    <Row className="g-3">
                        {items.map((plan) => (
                            <Col md={6} xl={3} key={plan.id}>
                                <div className="border rounded-3 p-3 h-100 d-flex flex-column">
                                    <h4 className="h6">{plan.name}</h4>
                                    <p className="fs-5 fw-semibold mb-1">{formatMoney(plan.price)}</p>
                                    <p className="text-secondary mb-2">{formatPlanContents(plan)}</p>
                                    {plan.benefits && <p className="small fc-pre-line">{plan.benefits}</p>}
                                    {blockedReason ? (
                                        <Button className="mt-auto" disabled aria-label={`Mua ${plan.name}`}>Mua gói</Button>
                                    ) : (
                                        <Link className="btn btn-primary mt-auto" to={`/my/checkout?plan=${plan.id}`} aria-label={`Mua ${plan.name}`}>Mua gói</Link>
                                    )}
                                </div>
                            </Col>
                        ))}
                    </Row>
                </section>
            ))}
        </Card>
    );
}
