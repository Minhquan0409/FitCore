import { useEffect } from 'react';
import { Button } from 'react-bootstrap';
import { Link, useParams } from 'react-router';
import { useAuth } from '../auth/AuthContext';
import { ErrorState, LoadingState } from '../components/States';
import useFetch from '../hooks/useFetch';
import { formatDate, formatDateTime, formatMoney, formatPeriod } from '../lib/format';

/** Phiếu thu để in hoặc lưu PDF; đứng ngoài khung ứng dụng nên trang in không dính thanh điều hướng. */
export default function PaymentReceipt() {
    const { id } = useParams();
    const { user } = useAuth();
    const { data, error, reload } = useFetch(`/api/payments/${id}/receipt`);
    const receipt = data?.data;

    // Trình duyệt lấy tiêu đề trang làm tên tệp PDF gợi ý.
    useEffect(() => {
        document.title = receipt ? `Phiếu thu ${receipt.code}` : 'Phiếu thu · FitCore';
    }, [receipt]);

    return (
        <main className="fc-receipt-page container py-4">
            <div className="d-flex justify-content-between gap-2 mb-3 d-print-none">
                <Link to={user.role.value === 'admin' ? '/admin/payments' : '/my/membership'} className="btn btn-outline-secondary">
                    Quay lại
                </Link>
                {receipt && <Button onClick={() => window.print()}>In / Lưu PDF</Button>}
            </div>

            {error && <ErrorState message={error} onRetry={reload} />}
            {!error && !receipt && <LoadingState />}
            {!error && receipt && <Receipt receipt={receipt} />}
        </main>
    );
}

function Receipt({ receipt }) {
    const rows = [
        ['Người nộp', `${receipt.member.name} (${receipt.member.member_code})`],
        ['Số điện thoại', receipt.member.phone],
        ['Nội dung', `Thanh toán gói tập ${receipt.plan_name}`],
        ['Thời lượng', [`${receipt.duration_days} ngày`, receipt.pt_sessions && `${receipt.pt_sessions} buổi PT`].filter(Boolean).join(', ')],
        ['Hiệu lực (tính đến ngày in)', receipt.start_date && (
            <>
                {formatPeriod(receipt.start_date, receipt.end_date)}
                {receipt.extended_from && (
                    <span className="d-block small text-secondary">
                        Hạn được cộng nối sau gói {receipt.extended_from.plan_name} (hết hạn {formatDate(receipt.extended_from.end_date)})
                    </span>
                )}
            </>
        )],
        ['Hình thức thanh toán', receipt.method],
        ['Mã tham chiếu', receipt.reference],
        ['Số tiền', <strong key="amount">{formatMoney(receipt.amount)}</strong>],
        ['Số tiền bằng chữ', <em key="words">{receipt.amount_in_words}</em>],
    ];

    return (
        <article className="fc-receipt">
            <header className="text-center border-bottom pb-3 mb-3">
                <p className="fw-bold fs-5 mb-1">{receipt.gym.name}</p>
                <p className="small mb-0">Địa chỉ: {receipt.gym.address}</p>
                <p className="small mb-0">Điện thoại: {receipt.gym.phone}</p>
            </header>

            <h1 className="h3 fw-bold text-center mb-1">PHIẾU THU</h1>
            <p className="text-center mb-4">Số: {receipt.code} · Ngày thu: {formatDateTime(receipt.paid_at)}</p>

            {receipt.refunded_at && (
                <p className="fc-receipt-refunded">ĐÃ HOÀN TIỀN ngày {formatDate(receipt.refunded_at.slice(0, 10))}</p>
            )}

            <dl className="row mb-4">
                {rows.filter(([, value]) => value).map(([label, value]) => (
                    <div key={label} className="d-contents">
                        <dt className="col-sm-4 fw-normal text-secondary">{label}</dt>
                        <dd className="col-sm-8">{value}</dd>
                    </div>
                ))}
            </dl>

            <div className="row text-center mb-5">
                {['Người nộp tiền', 'Người thu tiền'].map((signer) => (
                    <div key={signer} className="col-6">
                        <p className="fw-semibold mb-0">{signer}</p>
                        <p className="small text-secondary fst-italic fc-receipt-sign">(Ký, ghi rõ họ tên)</p>
                    </div>
                ))}
            </div>

            <p className="small text-secondary text-center mb-0">Phiếu thu nội bộ, không thay thế hóa đơn giá trị gia tăng.</p>
        </article>
    );
}
