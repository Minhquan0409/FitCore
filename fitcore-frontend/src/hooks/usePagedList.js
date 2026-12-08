import { useEffect, useState } from 'react';
import useFetch from './useFetch';

/** Danh sách phân trang có bộ lọc; đổi bộ lọc thì quay về trang 1. */
export default function usePagedList(url, initialFilters) {
    const [filters, setFilters] = useState({ page: 1, ...initialFilters });
    const params = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));
    const list = useFetch(url, params);

    // Trang hiện tại không còn dữ liệu (ví dụ sau khi đổi trạng thái): lùi về trang cuối.
    useEffect(() => {
        const meta = list.data?.meta;

        if (meta && meta.current_page > meta.last_page) {
            setFilters((current) => ({ ...current, page: meta.last_page }));
        }
    }, [list.data]);

    return {
        ...list,
        filters,
        filter: (name, value) => setFilters((current) => ({ ...current, [name]: value, page: 1 })),
        goTo: (page) => setFilters((current) => ({ ...current, page })),
    };
}
