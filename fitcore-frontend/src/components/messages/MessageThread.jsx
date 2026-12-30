import { useCallback, useEffect, useRef, useState } from 'react';
import { Button, Form } from 'react-bootstrap';
import { http, parseError } from '../../api/client';
import usePolling from '../../hooks/usePolling';
import { formatDateTime } from '../../lib/format';
import { announceMessagesChanged, newClientId } from '../../lib/messages';
import { EmptyState, ErrorState, LoadingState } from '../States';
import SubmitButton from '../SubmitButton';

const POLL_MS = 5_000;

const merge = (current, incoming) => [...new Map([...(current ?? []), ...incoming].map((message) => [message.id, message])).values()]
    .sort((a, b) => a.id - b.id);

/**
 * Khung chat của một hội thoại: tải tin, hỏi tin mới định kỳ, gửi và đánh dấu đã đọc.
 * `url` là API của hội thoại; `memberSide` cho biết người đang xem là hội viên hay Admin.
 * Đổi hội thoại phải đổi `key` để trạng thái không lẫn sang nhau.
 */
export default function MessageThread({ url, memberSide, emptyMessage, renderHeader }) {
    const [messages, setMessages] = useState(null);
    const [member, setMember] = useState(null);
    const [hasOlder, setHasOlder] = useState(false);
    const [maxLength, setMaxLength] = useState(2000);
    const [loadError, setLoadError] = useState(null);
    const [draft, setDraft] = useState('');
    const [sendError, setSendError] = useState(null);
    const [sending, setSending] = useState(false);
    const box = useRef(null);
    const alive = useRef(true);
    const loading = useRef(false);
    const loaded = useRef(false);
    // Mốc hỏi tin mới chỉ tiến theo tin đọc từ máy chủ: tin vừa gửi có thể đứng sau một tin chưa tải của phía bên kia.
    const cursor = useRef(0);
    const readUpTo = useRef(0);
    const attempt = useRef(null);

    useEffect(() => {
        alive.current = true;

        return () => {
            alive.current = false;
        };
    }, []);

    const markRead = useCallback(async (rows) => {
        const newest = Math.max(0, ...rows.filter((message) => message.from_member !== memberSide).map((message) => message.id));

        if (newest <= readUpTo.current) {
            return;
        }

        try {
            await http.post(`${url}/read`, { up_to: newest });
            readUpTo.current = newest;
            announceMessagesChanged();
        } catch {
            // Lần hỏi sau đọc được tin mới hơn sẽ đánh dấu lại.
        }
    }, [url, memberSide]);

    const load = useCallback(async () => {
        if (loading.current) {
            return;
        }

        loading.current = true;

        try {
            const { data } = await http.get(url, loaded.current ? { params: { after: cursor.current } } : undefined);

            if (!alive.current) {
                return;
            }

            if (!loaded.current) {
                loaded.current = true;
                setHasOlder(data.has_more);
            }

            cursor.current = Math.max(cursor.current, ...data.data.map((message) => message.id));
            setMessages((current) => merge(current, data.data));
            setMember(data.member ?? null);
            setMaxLength(data.max_length);
            setLoadError(null);
            markRead(data.data);
        } catch (failure) {
            // Lỗi khi hỏi định kỳ được bỏ qua; chỉ báo khi chưa tải được lần nào.
            if (!loaded.current && alive.current) {
                setLoadError(parseError(failure).message);
            }
        } finally {
            loading.current = false;
        }
    }, [url, markRead]);

    usePolling(load, POLL_MS);

    const lastId = messages?.at(-1)?.id;

    useEffect(() => {
        if (box.current) {
            box.current.scrollTop = box.current.scrollHeight;
        }
    }, [lastId]);

    const loadOlder = async () => {
        try {
            const { data } = await http.get(url, { params: { before: messages[0].id } });
            setMessages((current) => merge(current, data.data));
            setHasOlder(data.has_more);
        } catch (failure) {
            setSendError(parseError(failure).message);
        }
    };

    const send = async (event) => {
        event.preventDefault();
        const body = draft.trim();

        if (!body || sending) {
            return;
        }

        // Gửi lại đúng nội dung vừa lỗi thì giữ mã cũ, để máy chủ không lưu thành hai tin.
        if (attempt.current?.body !== body) {
            attempt.current = { body, client_id: newClientId() };
        }

        setSending(true);
        setSendError(null);

        try {
            const { data } = await http.post(url, attempt.current);
            attempt.current = null;
            setMessages((current) => merge(current, [data.data]));
            setDraft('');
            announceMessagesChanged();
            load();
        } catch (failure) {
            const { message, fields } = parseError(failure);
            setSendError(fields.body ?? message);
        }

        setSending(false);
    };

    const keyDown = (event) => {
        // Enter gửi, Shift+Enter xuống dòng; bỏ qua Enter đang chốt chữ của bộ gõ.
        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
            send(event);
        }
    };

    if (loadError) {
        return <ErrorState message={loadError} onRetry={load} />;
    }

    if (!messages) {
        return <LoadingState />;
    }

    const inactive = member?.active === false;

    return (
        <>
            {renderHeader?.(member)}

            <div ref={box} className="fc-thread d-flex flex-column gap-2 pe-1" role="log" aria-label="Nội dung trò chuyện">
                {hasOlder && (
                    <Button size="sm" variant="outline-secondary" className="align-self-center" onClick={loadOlder}>Xem tin cũ hơn</Button>
                )}
                {messages.length === 0 && <EmptyState message={emptyMessage} icon="chat-left-text" />}
                {messages.map((message) => {
                    const own = message.from_member === memberSide;

                    return (
                        <div key={message.id} className={`d-flex flex-column ${own ? 'align-items-end' : 'align-items-start'}`}>
                            <div className={`fc-msg ${own ? 'is-own' : ''}`}>{message.body}</div>
                            <div className="small text-secondary">
                                {message.mine ? 'Bạn' : message.sender} · {formatDateTime(message.created_at)}
                            </div>
                        </div>
                    );
                })}
            </div>

            {inactive ? (
                <p className="small text-secondary mt-3 mb-0">Hội viên đã ngừng hoạt động nên không thể nhắn thêm.</p>
            ) : (
                <form onSubmit={send} className="mt-3" noValidate>
                    <div className="d-flex gap-2 align-items-end">
                        <Form.Control
                            as="textarea"
                            rows={2}
                            aria-label="Tin nhắn"
                            placeholder="Nhập tin nhắn…"
                            maxLength={maxLength}
                            value={draft}
                            readOnly={sending}
                            isInvalid={Boolean(sendError)}
                            onChange={(event) => setDraft(event.target.value)}
                            onKeyDown={keyDown}
                        />
                        <SubmitButton loading={sending} disabled={sending || !draft.trim()}>Gửi</SubmitButton>
                    </div>
                    {sendError && <div className="small text-danger mt-1" role="alert">{sendError}</div>}
                </form>
            )}
        </>
    );
}
