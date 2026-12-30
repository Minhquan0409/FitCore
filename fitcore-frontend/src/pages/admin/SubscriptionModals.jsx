import { useState } from 'react';
import { http } from '../../api/client';
import FormField from '../../components/FormField';
import FormModal from '../../components/FormModal';
import { ErrorState } from '../../components/States';
import useFetch from '../../hooks/useFetch';
import { requestKey } from '../../lib/browser';
import { formatMoney, formatPlanContents } from '../../lib/format';

export function RegisterModal({ title, memberId, onSaved, onClose }) {
    const plans = useFetch('/api/admin/membership-plans/options');

    const submit = async (values) => {
        const { data } = await http.post(`/api/admin/members/${memberId}/subscriptions`, values);
        onSaved(data.data);
    };

    return (
        <FormModal title={title} initial={{ membership_plan_id: '' }} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    {plans.error && <ErrorState message={plans.error} onRetry={plans.reload} />}
                    <FormField as="select" name="membership_plan_id" label="Gói tập" value={values.membership_plan_id} onChange={change} error={errors.membership_plan_id}>
                        <option value="">{plans.data ? 'Chọn gói tập' : 'Đang tải…'}</option>
                        {plans.data?.data.map((plan) => (
                            <option key={plan.id} value={plan.id}>{plan.name} – {formatPlanContents(plan)} – {formatMoney(plan.price)}</option>
                        ))}
                    </FormField>
                    <p className="small text-secondary mb-0">
                        Gói được kích hoạt khi xác nhận thanh toán. Gym, Combo và từng bộ môn nối tiếp gói cùng nhóm còn hạn (buổi PT trong Combo dùng từ khi Combo bắt đầu). Gói PT dùng được ngay, hạn cộng nối vào hạn của số buổi còn lại.
                    </p>
                </>
            )}
        </FormModal>
    );
}

export function PaymentModal({ subscription, methods = [], onSaved, onClose }) {
    // Một khóa cho mỗi lần mở biểu mẫu: gửi lại không tạo giao dịch thứ hai.
    const [key] = useState(requestKey);

    const submit = async (values) => {
        const { data } = await http.post(`/api/admin/subscriptions/${subscription.id}/payments`, values);
        onSaved(data.data);
    };

    return (
        <FormModal title="Ghi nhận thanh toán" initial={{ method: 'cash', reference: '', note: '', idempotency_key: key }} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    <p>{subscription.plan_name}: <strong>{formatMoney(subscription.price)}</strong></p>
                    <FormField as="select" name="method" label="Phương thức" value={values.method} onChange={change} error={errors.method}>
                        {methods.map((method) => <option key={method.value} value={method.value}>{method.label}</option>)}
                    </FormField>
                    <FormField name="reference" label={values.method === 'bank_transfer' ? 'Mã giao dịch ngân hàng' : 'Số phiếu thu (không bắt buộc)'} value={values.reference} onChange={change} error={errors.reference} maxLength={100} />
                    <FormField name="note" label="Ghi chú" value={values.note} onChange={change} error={errors.note} maxLength={255} />
                </>
            )}
        </FormModal>
    );
}

export function SuspendModal({ subscription, onSaved, onClose }) {
    const submit = async (values) => {
        await http.post(`/api/admin/subscriptions/${subscription.id}/suspend`, values);
        onSaved();
    };

    return (
        <FormModal title={`Tạm ngưng ${subscription.plan_name}`} submitLabel="Tạm ngưng" initial={{ reason: '' }} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    <p className="small text-secondary">
                        Mọi gói còn hạn của hội viên (kể cả PT, lớp bộ môn và gói nối tiếp) ngưng từ hôm nay. Khi mở lại, số ngày đã ngưng được cộng bù.
                    </p>
                    <FormField name="reason" label="Lý do tạm ngưng" value={values.reason} onChange={change} error={errors.reason} maxLength={255} />
                </>
            )}
        </FormModal>
    );
}

export function CancelModal({ subscription, onSaved, onClose }) {
    const submit = async (values) => {
        await http.post(`/api/admin/subscriptions/${subscription.id}/cancel`, values);
        onSaved();
    };

    return (
        <FormModal title={`Hủy ${subscription.plan_name}`} submitLabel="Hủy gói" initial={{ reason: '' }} onSubmit={submit} onClose={onClose}>
            {({ values, change, errors }) => (
                <>
                    <p className="small text-secondary">
                        Không hoàn tác được. Hủy gói không hoàn tiền (nếu cần, dùng “Hoàn tiền” tại giao dịch). Gói nối tiếp phía sau được kéo lên, hạn PT đã cộng nối được rút lại.
                    </p>
                    <FormField name="reason" label="Lý do hủy" value={values.reason} onChange={change} error={errors.reason} maxLength={255} />
                </>
            )}
        </FormModal>
    );
}
