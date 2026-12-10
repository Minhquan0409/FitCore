import ProgressPanel from '../../components/care/ProgressPanel';

/** Số đo của hội viên đang đăng nhập: xem lịch sử, biểu đồ và tự ghi số đo mới. */
export default function MyProgress() {
    return <ProgressPanel url="/api/my/progress" canRecord />;
}
