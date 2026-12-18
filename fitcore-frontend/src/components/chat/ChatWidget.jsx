import { useEffect, useRef, useState } from 'react';
import useChat from '../../hooks/useChat';
import ChatPanel from './ChatPanel';

/**
 * Nút nổi và khung chat của trợ lý, hiện ở mọi trang hội viên. Chưa gọi API nào cho tới khi hội viên mở khung,
 * và tin nhắn được giữ khi đóng rồi mở lại.
 */
export default function ChatWidget() {
    const [open, setOpen] = useState(false);
    const chat = useChat();
    const panel = useRef(null);
    const { phase, load } = chat;

    useEffect(() => {
        if (open && phase === 'idle') {
            load();
        }
    }, [open, phase, load]);

    useEffect(() => {
        if (open) {
            panel.current?.focus();
        }
    }, [open]);

    // Hộp thoại xác nhận bên trong render ra ngoài khung nhưng sự kiện vẫn nổi lên đây; chỉ đóng khi Escape xảy ra trong khung.
    const closeOnEscape = (event) => {
        if (event.key === 'Escape' && panel.current?.contains(event.target)) {
            setOpen(false);
        }
    };

    return (
        <>
            {open && (
                <section
                    ref={panel}
                    tabIndex={-1}
                    role="dialog"
                    aria-label="Trợ lý FitCore"
                    className="fc-chat-panel"
                    onKeyDown={closeOnEscape}
                >
                    <header className="fc-chat-head">
                        <h2 className="h6 mb-0">Trợ lý FitCore</h2>
                        <button type="button" className="btn-close btn-close-white" aria-label="Đóng trợ lý" onClick={() => setOpen(false)} />
                    </header>
                    <ChatPanel chat={chat} />
                </section>
            )}

            <button
                type="button"
                className="fc-chat-toggle"
                aria-expanded={open}
                aria-label={open ? 'Đóng trợ lý FitCore' : 'Mở trợ lý FitCore'}
                onClick={() => setOpen((current) => !current)}
            >
                <i className={`bi ${open ? 'bi-x-lg' : 'bi-chat-dots-fill'}`} aria-hidden="true" />
            </button>
        </>
    );
}
