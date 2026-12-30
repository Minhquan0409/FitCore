import { useState } from 'react';
import { Alert, Button, Col, Form, Row } from 'react-bootstrap';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { http, parseError } from '../../api/client';
import { useAuth } from '../../auth/AuthContext';
import Card from '../../components/Card';
import { EmptyState, ErrorState, LoadingState } from '../../components/States';
import SubmitButton from '../../components/SubmitButton';
import useFetch from '../../hooks/useFetch';
import { requestKey } from '../../lib/browser';
import { formatDate, formatMoney, formatPlanContents } from '../../lib/format';

const TRANSFER = 'bank_transfer';

const METHOD_DETAILS = {
    vnpay: { icon: 'qr-code', note: 'Bạn không cần nhập thông tin thẻ trên FitCore. Gói được kích hoạt ngay khi giao dịch thành công.' },
    momo: { icon: 'phone', note: 'Bạn không cần nhập mật khẩu ví trên FitCore. Gói được kích hoạt ngay khi giao dịch thành công.' },
    [TRANSFER]: { icon: 'bank', note: 'Gói được kích hoạt sau khi quầy đối chiếu và xác nhận đã nhận tiền.' },
};

/** Trang thanh toán: trả đơn đang chờ, hoặc mua gói chọn qua ?plan=. Giá và điều kiện do máy chủ quyết định. */
export default function Checkout() {
    const [params] = useSearchParams();
    const subscriptions = useFetch('/api/my/subscriptions');
    const shop = useFetch('/api/my/plans');
    const back = <p><Link to="/my/membership"><i className="bi bi-arrow-left" aria-hidden="true" /> Gói tập của tôi</Link></p>;
    const error = subscriptions.error ?? shop.error;

    if (error) {
        const retry = () => {
            subscriptions.reload();
            shop.reload();
        };

        return <>{back}<ErrorState message={error} onRetry={retry} /></>;
    }

    if (!subscriptions.data || !shop.data) {
        return <LoadingState />;
    }

    const { pending, suspended } = subscriptions.data.summary;
    const plan = shop.data.data.find((item) => String(item.id) === params.get('plan'));

    if (suspended) {
        return <>{back}<Alert variant="warning">Bạn đang tạm ngưng gói tập. Hãy liên hệ quầy để mở lại trước khi thanh toán.</Alert></>;
    }

    if (!pending && !plan) {
        return <>{back}<EmptyState message="Không có đơn nào cần thanh toán. Hãy chọn một gói tập đang bán." /></>;
    }

    return (
        <>
            {back}
            <CheckoutForm order={pending} plan={plan} methods={shop.data.methods} comboStartsOn={shop.data.combo_starts_on} reload={subscriptions.reload} />
        </>
    );
}

function CheckoutForm({ order, plan, methods, comboStartsOn, reload }) {
    const { user } = useAuth();
    const navigate = useNavigate();
    const choices = [...methods.online, ...(methods.bank_transfer ? [{ value: TRANSFER, label: 'Chuyển khoản' }] : [])];
    const [method, setMethod] = useState(choices[0]?.value);
    const [reference, setReference] = useState('');
    const [errors, setErrors] = useState({});
    const [loading, setLoading] = useState(false);
    const [key] = useState(requestKey);

    const waiting = order?.payments.find((payment) => payment.status.value === 'pending');
    const selected = choices.find((choice) => choice.value === method);
    const transfer = method === TRANSFER;
    const delayedCombo = comboStartsOn && (order ?? plan).category.value === 'combo';
    const item = order
        ? { name: order.plan_name, contents: formatPlanContents({ duration_days: order.duration_days, pt_sessions: order.pt?.total }), price: order.price }
        : { name: plan.name, contents: formatPlanContents(plan), price: plan.price };

    const finish = (variant, message) => navigate('/my/membership', { state: { flash: { variant, message } } });

    const createOrder = async () => {
        const { data } = await http.post('/api/my/subscriptions', { membership_plan_id: plan.id });

        return data.data.id;
    };

    const attempt = async (action) => {
        setLoading(true);
        setErrors({});

        try {
            await action();
        } catch (failure) {
            const { message, fields } = parseError(failure);
            const general = fields.method ?? fields.membership_plan_id ?? fields.subscription;
            setErrors({ reference: fields.reference, general: general ?? (fields.reference ? null : message) });

            // Đơn có thể đã được tạo trước khi bước thanh toán lỗi: tải lại để không đặt trùng.
            if (!order) {
                await reload();
            }

            setLoading(false);
        }
    };

    const pay = (event) => {
        event.preventDefault();

        return attempt(async () => {
            const orderId = order?.id ?? await createOrder();

            // Chuyển khoản cần nội dung theo mã đơn, nên tạo đơn trước rồi mới khai mã giao dịch.
            if (transfer && !order) {
                await reload();
                setLoading(false);

                return;
            }

            if (transfer) {
                const { data } = await http.post(`/api/my/subscriptions/${orderId}/bank-transfer`, { reference, idempotency_key: key });
                finish('success', `Đã gửi thông tin chuyển khoản ${data.data.code}, vui lòng chờ xác nhận.`);

                return;
            }

            const { data } = await http.post(`/api/my/subscriptions/${orderId}/pay`, { method, idempotency_key: key });
            const payment = data.data;
            finish(
                payment.status.value === 'paid' ? 'success' : 'danger',
                `Giao dịch ${payment.code} qua ${payment.method.label}: ${payment.status.label}.`,
            );
        });
    };

    const payLater = () => attempt(async () => {
        await createOrder();
        finish('success', `Đã đặt ${item.name}. Bạn có thể thanh toán sau tại mục đơn chờ.`);
    });

    const submitLabel = () => {
        if (!transfer) {
            return 'Xác nhận & Thanh toán';
        }

        return order ? 'Tôi đã chuyển khoản' : 'Tạo đơn chuyển khoản';
    };

    return (
        <form onSubmit={pay} noValidate>
            {order && plan && order.plan_name !== plan.name && (
                <Alert variant="info">Bạn đang có đơn {order.plan_name} chờ thanh toán. Hãy thanh toán hoặc hủy đơn này trước khi mua gói khác.</Alert>
            )}
            {errors.general && <Alert variant="danger">{errors.general}</Alert>}
            {delayedCombo && (
                <Alert variant="warning">
                    Combo này bắt đầu từ {formatDate(comboStartsOn)}, sau gói Gym hoặc Combo hiện tại. Buổi PT trong Combo cũng chỉ dùng được từ ngày đó; muốn tập PT ngay, hãy mua gói PT lẻ.
                </Alert>
            )}

            <Row>
                <Col lg={8}>
                    <Card title={<StepTitle number="1">Thông tin hội viên</StepTitle>}>
                        <Row as="dl" className="g-3 mb-2">
                            {[['Họ và tên', user.name], ['Email', user.email], ['Số điện thoại', user.phone ?? '—']].map(([label, value]) => (
                                <Col sm={6} key={label}>
                                    <dt className="small text-secondary fw-normal">{label}</dt>
                                    <dd className="mb-0 border rounded-3 px-3 py-2 text-break">{value}</dd>
                                </Col>
                            ))}
                        </Row>
                        <Link to="/profile" className="small">Cập nhật hồ sơ</Link>
                    </Card>

                    <Card title={<StepTitle number="2">Phương thức thanh toán</StepTitle>}>
                        {waiting && (
                            <p className="mb-0">
                                Giao dịch {waiting.code} ({waiting.method.label}{waiting.reference ? `, mã ${waiting.reference}` : ''}) đang chờ quầy xác nhận. Gói được kích hoạt sau khi xác nhận.
                            </p>
                        )}
                        {!waiting && choices.length === 0 && (
                            <p className="mb-0 text-secondary">Chưa mở thanh toán trực tuyến, vui lòng thanh toán tại quầy lễ tân.</p>
                        )}
                        {!waiting && selected && (
                            <>
                                <fieldset className="fc-methods mb-3">
                                    <legend className="visually-hidden">Phương thức thanh toán</legend>
                                    {choices.map((choice) => (
                                        <label key={choice.value} className="fc-method">
                                            <input type="radio" name="method" className="visually-hidden" value={choice.value} checked={method === choice.value} onChange={() => setMethod(choice.value)} />
                                            <i className={`bi bi-${METHOD_DETAILS[choice.value]?.icon ?? 'credit-card'} fs-3`} aria-hidden="true" />
                                            <span className="fw-semibold">{choice.label}</span>
                                        </label>
                                    ))}
                                </fieldset>

                                <div className="border rounded-3 p-3 bg-body-tertiary">
                                    <p className="fw-semibold mb-1">{transfer ? 'Chuyển khoản ngân hàng' : `Thanh toán qua cổng ${selected.label}`}</p>
                                    <p className="small text-secondary mb-0">{METHOD_DETAILS[method]?.note}</p>
                                    {transfer && order && (
                                        <div className="mt-3">
                                            <BankDetails bank={methods.bank_transfer} order={order} />
                                            <Form.Group controlId="reference">
                                                <Form.Label>Mã giao dịch ngân hàng</Form.Label>
                                                <Form.Control value={reference} maxLength={100} isInvalid={Boolean(errors.reference)} onChange={(event) => setReference(event.target.value)} />
                                                {errors.reference && <Form.Control.Feedback type="invalid">{errors.reference}</Form.Control.Feedback>}
                                            </Form.Group>
                                        </div>
                                    )}
                                </div>
                            </>
                        )}
                    </Card>
                </Col>

                <Col lg={4}>
                    <div className="fc-checkout-summary">
                        <Card title="Chi tiết đơn hàng">
                            <p className="fw-semibold fs-5 mb-0">{item.name}</p>
                            <p className="text-secondary">{item.contents}</p>
                            <div className="d-flex justify-content-between gap-2 border-top pt-3">
                                <span className="text-secondary">Giá gói</span>
                                <span>{formatMoney(item.price)}</span>
                            </div>
                            <div className="d-flex flex-wrap justify-content-between align-items-baseline gap-2 border-top mt-3 pt-3 mb-3">
                                <span className="small fw-semibold text-uppercase">Tổng thanh toán</span>
                                <span className="fs-3 fw-bold" data-testid="checkout-total">{formatMoney(item.price)}</span>
                            </div>

                            {!waiting && selected && (
                                <SubmitButton variant="primary" size="lg" className="w-100 mb-2 fc-btn" loading={loading}>{submitLabel()}</SubmitButton>
                            )}
                            {!order && (
                                <Button variant="outline-secondary" className="w-100 mb-2" disabled={loading} onClick={payLater}>Đặt gói (thanh toán sau)</Button>
                            )}
                            <p className="small text-secondary text-center mb-0">Gói tập được kích hoạt sau khi thanh toán thành công.</p>
                        </Card>
                    </div>
                </Col>
            </Row>
        </form>
    );
}

function StepTitle({ number, children }) {
    return (
        <span className="d-inline-flex align-items-center gap-2">
            <span className="fc-step" aria-hidden="true">{number}</span>
            {children}
        </span>
    );
}

function BankDetails({ bank, order }) {
    return (
        <dl className="mb-3">
            {[
                ['Ngân hàng', bank.name],
                ['Số tài khoản', bank.account_number],
                ['Chủ tài khoản', bank.account_holder],
                ['Số tiền', formatMoney(order.price)],
                ['Nội dung', order.transfer_content],
            ].map(([label, value]) => (
                <div className="row g-0" key={label}>
                    <dt className="col-5 text-secondary fw-normal">{label}</dt>
                    <dd className="col-7 mb-1 fw-semibold text-break">{value}</dd>
                </div>
            ))}
        </dl>
    );
}
