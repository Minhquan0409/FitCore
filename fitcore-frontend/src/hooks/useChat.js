import { useCallback, useRef, useState } from 'react';
import { http } from '../api/client';

// Backend gọi tối đa 4 lượt tới dịch vụ AI cho một câu hỏi, nên chờ lâu hơn mức 15 giây dùng chung.
const ASK_TIMEOUT_MS = 60000;

/**
 * Lý do một câu hỏi không được trả lời, dùng thông điệp tiếng Việt do backend gửi khi có
 * (hết hạn mức, chưa đồng ý, AI quá tải...); các lỗi còn lại dùng thông điệp chung.
 */
export function describeAskError(error) {
    const { response } = error;

    if (response?.data?.code && response.data.message) {
        return response.data.message;
    }

    if (response?.status === 422) {
        return Object.values(response.data.errors ?? {})[0]?.[0] ?? 'Câu hỏi không hợp lệ.';
    }

    if (error.code === 'ECONNABORTED') {
        return 'Trợ lý trả lời quá lâu. Hãy thử lại hoặc dùng các nút hỏi nhanh.';
    }

    if (response?.status === 429) {
        return 'Bạn thao tác quá nhanh, vui lòng thử lại sau.';
    }

    if (response?.status === 401 || response?.status === 403) {
        return 'Bạn không có quyền dùng trợ lý.';
    }

    return 'Không kết nối được máy chủ, vui lòng thử lại.';
}

/**
 * Trạng thái của khung trò chuyện với trợ lý: tải trạng thái và lịch sử, câu hỏi nhanh (lấy từ database),
 * câu hỏi tự do (qua AI), đồng ý và rút lại đồng ý. Quy tắc (hạn mức, điều kiện) do backend quyết định;
 * ở đây chỉ trình bày kết quả.
 */
export default function useChat() {
    const [phase, setPhase] = useState('idle'); // idle | loading | ready | error
    const [status, setStatus] = useState(null);
    const [actions, setActions] = useState([]);
    const [messages, setMessages] = useState([]);
    const [pending, setPending] = useState(false);
    const [consenting, setConsenting] = useState(false);
    const counter = useRef(0);
    const busy = useRef(false);

    const append = useCallback((message) => {
        counter.current += 1;
        setMessages((current) => [...current, { id: `m${counter.current}`, cards: [], ...message }]);
    }, []);

    /** Tải trạng thái, nút hỏi nhanh và (nếu đã đồng ý) lịch sử. Chỉ gọi khi hội viên mở khung chat. */
    const load = useCallback(async () => {
        setPhase('loading');

        try {
            const [{ data: statusBody }, { data: actionsBody }] = await Promise.all([
                http.get('/api/my/chat/status'),
                http.get('/api/my/chat/quick-actions'),
            ]);

            const history = statusBody.data.enabled && statusBody.data.consented
                ? (await http.get('/api/my/chat/history')).data.data
                : [];

            setStatus(statusBody.data);
            setActions(actionsBody.data);
            setMessages((current) => (current.length > 0 ? current : history.flatMap((turn) => [
                { id: `h${turn.id}q`, role: 'user', text: turn.question, cards: [] },
                { id: `h${turn.id}a`, role: 'assistant', text: turn.reply, cards: [] },
            ])));
            setPhase('ready');
        } catch {
            setPhase('error');
        }
    }, []);

    /** Chạy một thao tác gửi; bỏ qua nếu đang có thao tác khác để không gửi trùng. */
    const guarded = useCallback(async (run) => {
        if (busy.current) {
            return;
        }

        busy.current = true;
        setPending(true);

        try {
            await run();
        } finally {
            busy.current = false;
            setPending(false);
        }
    }, []);

    const quick = useCallback((action) => guarded(async () => {
        append({ role: 'user', text: action.label });

        try {
            const { data } = await http.post('/api/my/chat/quick', { key: action.key });
            append({ role: 'assistant', text: data.data.reply, cards: data.data.cards ?? [] });
        } catch (error) {
            append({ role: 'error', text: describeAskError(error) });
        }
    }), [append, guarded]);

    const ask = useCallback((text) => guarded(async () => {
        append({ role: 'user', text });

        try {
            const { data } = await http.post('/api/my/chat/messages', { message: text }, { timeout: ASK_TIMEOUT_MS });
            append({ role: 'assistant', text: data.data.reply, cards: data.data.cards ?? [] });
        } catch (error) {
            append({ role: 'error', text: describeAskError(error) });

            // Trạng thái đã đổi ở máy chủ (rút đồng ý ở tab khác, tính năng bị tắt): cập nhật lại giao diện.
            const code = error.response?.data?.code;

            if (code === 'consent_required') {
                setStatus((current) => ({ ...current, consented: false }));
            } else if (code === 'chat_disabled') {
                setStatus((current) => ({ ...current, enabled: false }));
            }
        }
    }), [append, guarded]);

    const giveConsent = useCallback(async () => {
        setConsenting(true);

        try {
            const { data } = await http.put('/api/my/chat/consent');
            setStatus((current) => ({ ...current, consented: true, consented_at: data.data.consented_at }));

            return true;
        } catch (error) {
            append({ role: 'error', text: describeAskError(error) });

            return false;
        } finally {
            setConsenting(false);
        }
    }, [append]);

    /** Rút lại đồng ý: backend xóa lịch sử, giao diện cũng bỏ các tin nhắn đang hiện. */
    const withdrawConsent = useCallback(async () => {
        try {
            await http.delete('/api/my/chat/consent');
            setStatus((current) => ({ ...current, consented: false, consented_at: null }));
            setMessages([]);

            return true;
        } catch (error) {
            append({ role: 'error', text: describeAskError(error) });

            return false;
        }
    }, [append]);

    return { phase, status, actions, messages, pending, consenting, load, quick, ask, giveConsent, withdrawConsent };
}
