import { useCallback, useEffect, useRef, useState } from 'react';
import { http, parseError } from '../api/client';

/** Tải một API GET; giữ dữ liệu, lỗi và cho tải lại. Phản hồi cũ bị bỏ qua. */
export default function useFetch(url, params) {
    const [state, setState] = useState({ data: null, error: null, fields: {} });
    const latest = useRef(0);
    const query = JSON.stringify(params ?? null);

    const reload = useCallback(async () => {
        const request = ++latest.current;
        setState((current) => ({ ...current, error: null }));

        try {
            const { data } = await http.get(url, { params: JSON.parse(query) ?? undefined });

            if (request === latest.current) {
                setState({ data, error: null, fields: {} });
            }
        } catch (error) {
            if (request === latest.current) {
                const { message, fields } = parseError(error);
                setState((current) => ({ ...current, error: message, fields }));
            }
        }
    }, [url, query]);

    useEffect(() => {
        reload();
    }, [reload]);

    const setData = useCallback((data) => setState({ data, error: null, fields: {} }), []);

    return { ...state, reload, setData };
}
