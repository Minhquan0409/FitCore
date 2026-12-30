import Card from '../../components/Card';
import MessageThread from '../../components/messages/MessageThread';

export default function MyMessages() {
    return (
        <Card title="Nhắn tin với FitCore">
            <p className="small text-secondary">Quản trị viên phòng tập sẽ trả lời bạn tại đây.</p>
            <MessageThread url="/api/my/messages" memberSide emptyMessage="Chưa có tin nhắn. Hãy gửi câu hỏi cho phòng tập." />
        </Card>
    );
}
