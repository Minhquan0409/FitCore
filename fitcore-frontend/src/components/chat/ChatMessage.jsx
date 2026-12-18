import ChatCards from './ChatCards';

/**
 * Một tin nhắn. Nội dung luôn là chữ thuần do React tự escape (xuống dòng giữ bằng CSS),
 * vì câu trả lời của AI là nội dung không đáng tin; không bao giờ chèn HTML thô.
 */
export default function ChatMessage({ message }) {
    const { role, text, cards } = message;

    if (role === 'error') {
        return (
            <div className="fc-chat-row">
                <div className="fc-chat-bubble fc-chat-error" role="alert">{text}</div>
            </div>
        );
    }

    return (
        <div className={`fc-chat-row ${role === 'user' ? 'is-user' : ''}`}>
            <div className={`fc-chat-bubble ${role === 'user' ? 'fc-chat-user' : 'fc-chat-assistant'}`}>
                <span className="visually-hidden">{role === 'user' ? 'Bạn: ' : 'Trợ lý: '}</span>
                <div className="fc-pre-line">{text}</div>
                <ChatCards cards={cards ?? []} />
            </div>
        </div>
    );
}
