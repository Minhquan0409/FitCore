import { useState } from 'react';
import { Button } from 'react-bootstrap';
import { Link } from 'react-router';
import { http, parseError } from '../../api/client';
import ConfirmModal from '../../components/ConfirmModal';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import { formatMoney } from '../../lib/format';

/** Thao tác trên một giao dịch, theo quyền máy chủ trả về; onDone nhận thông báo để nơi gọi tải lại. */
export default function PaymentActions({ payment, onDone }) {
    const [confirming, setConfirming] = useState(false);
    const [closing, setClosing] = useState(false);
    const [refunding, setRefunding] = useState(false);

    const confirm = async () => {
        let flash = { variant: 'success', message: `Đã xác nhận ${payment.code} và kích hoạt gói.` };

        try {
            await http.post(`/api/admin/payments/${payment.id}/confirm`);
        } catch (failure) {
            const { message, fields } = parseError(failure);
            flash = { variant: 'danger', message: fields.payment ?? message };
        }

        setConfirming(false);
        await onDone(flash);
    };

    const close = async (values) => {
        await http.post(`/api/admin/payments/${payment.id}/close`, values);
        setClosing(false);
        await onDone({ variant: 'success', message: `Đã đóng giao dịch ${payment.code}.` });
    };

    const refund = async (values) => {
        await http.post(`/api/admin/payments/${payment.id}/refund`, values);
        setRefunding(false);
        await onDone({ variant: 'success', message: `Đã ghi nhận hoàn tiền ${payment.code}.` });
    };

    const pending = payment.status.value === 'pending';

    return (
        <span className="d-inline-flex flex-wrap gap-2">
            {payment.has_receipt && (
                <Link className="btn btn-sm btn-outline-secondary text-nowrap" to={`/payments/${payment.id}/receipt`} aria-label={`Phiếu thu ${payment.code}`}>Phiếu thu</Link>
            )}
            {payment.can_confirm && (
                <Button size="sm" variant="outline-success" onClick={() => setConfirming(true)} aria-label={`Xác nhận ${payment.code}`}>Xác nhận</Button>
            )}
            {pending && (
                <Button size="sm" variant="outline-danger" onClick={() => setClosing(true)} aria-label={`Đóng ${payment.code}`}>Đóng</Button>
            )}
            {payment.can_refund && (
                <Button size="sm" variant="outline-danger" className="text-nowrap" onClick={() => setRefunding(true)} aria-label={`Hoàn tiền ${payment.code}`}>Hoàn tiền</Button>
            )}

            <ConfirmModal show={confirming} title="Xác nhận đã nhận tiền" onConfirm={confirm} onClose={() => setConfirming(false)}>
                Xác nhận đã nhận đủ {formatMoney(payment.amount)} ({payment.method.label}) cho {payment.code}. Gói tập sẽ được kích hoạt.
            </ConfirmModal>

            {closing && (
                <FormModal title={`Đóng giao dịch ${payment.code}`} submitLabel="Đóng giao dịch" initial={{ status: 'failed', note: '' }} onSubmit={close} onClose={() => setClosing(false)}>
                    {({ values, change, errors }) => (
                        <>
                            <FormField as="select" name="status" label="Kết quả" value={values.status} onChange={change} error={errors.status}>
                                <option value="failed">Thất bại (không nhận được tiền)</option>
                                <option value="cancelled">Hủy (ghi nhận nhầm)</option>
                            </FormField>
                            <FormField name="note" label="Ghi chú" value={values.note} onChange={change} error={errors.note} maxLength={255} />
                        </>
                    )}
                </FormModal>
            )}

            {refunding && (
                <FormModal title={`Hoàn tiền ${payment.code}`} submitLabel="Hoàn tiền" initial={{ reason: '' }} onSubmit={refund} onClose={() => setRefunding(false)}>
                    {({ values, change, errors }) => (
                        <>
                            <p className="small text-secondary">
                                Hoàn toàn bộ {formatMoney(payment.amount)}; không hoàn tác được. Gói bị hủy nếu không còn khoản thu nào khác.
                                Hệ thống chỉ ghi nhận, việc trả tiền thực hiện bên ngoài.
                            </p>
                            <FormField name="reason" label="Lý do hoàn tiền" value={values.reason} onChange={change} error={errors.reason} maxLength={200} />
                        </>
                    )}
                </FormModal>
            )}
        </span>
    );
}
