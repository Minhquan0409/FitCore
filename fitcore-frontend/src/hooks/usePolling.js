import { useEffect } from 'react';

/** Gọi lại theo chu kỳ, tạm dừng khi tab bị ẩn và gọi ngay khi quay lại. `callback` phải ổn định (useCallback). */
export default function usePolling(callback, ms, { immediate = true } = {}) {
    useEffect(() => {
        const tick = () => {
            if (!document.hidden) {
                callback();
            }
        };

        if (immediate) {
            callback();
        }

        const timer = setInterval(tick, ms);
        document.addEventListener('visibilitychange', tick);

        return () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', tick);
        };
    }, [callback, ms, immediate]);
}
