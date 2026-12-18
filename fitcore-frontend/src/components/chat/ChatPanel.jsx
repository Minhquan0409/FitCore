import { useEffect, useRef, useState } from 'react';
import { Button, Form } from 'react-bootstrap';
import ConfirmModal from '../ConfirmModal';
import { ErrorState, LoadingState } from '../States';
import SubmitButton from '../SubmitButton';
import ChatMessage from './ChatMessage';

function ConsentNotice({ onGive, loading }) {
    return (
        <div className="fc-chat-consent">
            <p className="fw-semibold mb-1">Trước khi hỏi trợ lý AI</p>
            <p className="small mb-2">
                Để trả lời, trợ lý sẽ gửi tới dịch vụ AI của Google (Gemini) những thông tin tập luyện của bạn mà câu hỏi cần:
                gói tập, điểm danh, kế hoạch tập, thực đơn và lịch lớp. Họ tên, email, số điện thoại, địa chỉ và ngày sinh
                không được gửi.
            </p>
            <p className="small mb-2">
                Câu hỏi và câu trả lời được lưu 30 ngày. Bạn có thể rút lại đồng ý bất cứ lúc nào, lịch sử sẽ bị xóa.
                Các nút hỏi nhanh phía trên không dùng AI nên không cần đồng ý.
            </p>
            <SubmitButton type="button" size="sm" loading={loading} onClick={onGive}>Đồng ý và dùng trợ lý AI</SubmitButton>
        </div>
    );
}

function Composer({ maxLength, pending, onSend, onWithdraw }) {
    const [text, setText] = useState('');
    const trimmed = text.trim();

    const submit = (event) => {
        event.preventDefault();

        if (!trimmed || pending) {
            return;
        }

        onSend(trimmed);
        setText('');
    };

    // Enter gửi, Shift+Enter xuống dòng; không gửi khi đang gõ dấu tiếng Việt (IME).
    const onKeyDown = (event) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
            submit(event);
        }
    };

    return (
        <>
            <Form onSubmit={submit} className="d-flex gap-2 align-items-end">
                <Form.Group className="flex-grow-1" controlId="fc-chat-input">
                    <Form.Label className="visually-hidden">Câu hỏi cho trợ lý</Form.Label>
                    <Form.Control
                        as="textarea"
                        rows={2}
                        size="sm"
                        maxLength={maxLength}
                        placeholder="Nhập câu hỏi…"
                        value={text}
                        onChange={(event) => setText(event.target.value)}
                        onKeyDown={onKeyDown}
                    />
                </Form.Group>
                <Button type="submit" size="sm" disabled={!trimmed || pending} aria-label="Gửi câu hỏi">
                    <i className="bi bi-send" aria-hidden="true" />
                </Button>
            </Form>
            <div className="d-flex justify-content-between small text-secondary mt-1">
                <span>{text.length}/{maxLength}</span>
                <button type="button" className="btn btn-link btn-sm p-0 text-secondary" onClick={onWithdraw}>Rút lại đồng ý</button>
            </div>
        </>
    );
}

/** Nội dung khung chat: lời chào, tin nhắn, nút hỏi nhanh và ô nhập (hoặc hộp xin đồng ý). */
export default function ChatPanel({ chat }) {
    const { phase, status, actions, messages, pending, consenting, load, quick, ask, giveConsent, withdrawConsent } = chat;
    const [confirmingWithdraw, setConfirmingWithdraw] = useState(false);
    const log = useRef(null);

    useEffect(() => {
        if (log.current) {
            log.current.scrollTop = log.current.scrollHeight;
        }
    }, [messages, pending, phase]);

    if (phase === 'idle' || phase === 'loading') {
        return <div className="fc-chat-body"><LoadingState message="Đang mở trợ lý…" /></div>;
    }

    if (phase === 'error') {
        return <div className="fc-chat-body"><ErrorState message="Không tải được trợ lý." onRetry={load} /></div>;
    }

    return (
        <>
            <div className="fc-chat-body" ref={log} role="log" aria-live="polite" aria-label="Cuộc trò chuyện">
                {messages.length === 0 && (
                    <p className="small text-secondary mb-0">
                        Xin chào! Bấm một câu hỏi nhanh bên dưới
                        {status.enabled ? ' hoặc nhập câu hỏi của bạn.' : '.'}
                    </p>
                )}
                {messages.map((message) => <ChatMessage key={message.id} message={message} />)}
                {pending && <div className="small text-secondary" role="status">Trợ lý đang soạn câu trả lời…</div>}
            </div>

            <div className="fc-chat-foot">
                <div className="fc-chat-chips" role="group" aria-label="Câu hỏi nhanh">
                    {actions.map((action) => (
                        <button key={action.key} type="button" className="fc-chat-chip" disabled={pending} onClick={() => quick(action)}>
                            {action.label}
                        </button>
                    ))}
                </div>

                {!status.enabled && (
                    <p className="small text-secondary mt-2 mb-0">Trợ lý AI hiện chưa được bật, bạn vẫn dùng được các câu hỏi nhanh.</p>
                )}
                {status.enabled && !status.consented && <ConsentNotice onGive={giveConsent} loading={consenting} />}
                {status.enabled && status.consented && (
                    <div className="mt-2">
                        <Composer
                            maxLength={status.max_question_length}
                            pending={pending}
                            onSend={ask}
                            onWithdraw={() => setConfirmingWithdraw(true)}
                        />
                    </div>
                )}
            </div>

            <ConfirmModal
                show={confirmingWithdraw}
                title="Rút lại đồng ý"
                confirmLabel="Rút lại đồng ý"
                onClose={() => setConfirmingWithdraw(false)}
                onConfirm={async () => {
                    if (await withdrawConsent()) {
                        setConfirmingWithdraw(false);
                    }
                }}
            >
                Trợ lý sẽ không dùng dữ liệu tập luyện của bạn nữa và toàn bộ lịch sử trò chuyện đã lưu sẽ bị xóa.
            </ConfirmModal>
        </>
    );
}
