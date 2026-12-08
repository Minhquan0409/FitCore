import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { http, parseError } from '../api/client';

const AuthContext = createContext(null);

export const useAuth = () => useContext(AuthContext);

const signedOut = { status: 'ready', user: null, error: null, expired: false, loggedOut: false };

/** Trạng thái người đăng nhập, luôn lấy từ máy chủ; không lưu gì trong trình duyệt. */
export function AuthProvider({ children }) {
    const [state, setState] = useState({ ...signedOut, status: 'loading' });

    const refresh = useCallback(async () => {
        try {
            const { data } = await http.get('/api/auth/me');
            setState({ ...signedOut, user: data.data });
        } catch (error) {
            if (error.response?.status === 401) {
                setState(signedOut);
            } else {
                setState({ ...signedOut, status: 'error', error: parseError(error).message });
            }
        }
    }, []);

    useEffect(() => {
        refresh();
    }, [refresh]);

    // Bất kỳ API nào trả 401 nghĩa là phiên đã hết hoặc tài khoản bị khóa.
    useEffect(() => {
        const id = http.interceptors.response.use(undefined, (error) => {
            if (error.response?.status === 401) {
                setState((current) => (current.user ? { ...signedOut, expired: true } : current));
            }

            return Promise.reject(error);
        });

        return () => http.interceptors.response.eject(id);
    }, []);

    const setUser = useCallback((user) => setState({ ...signedOut, user }), []);

    const login = useCallback(async (credentials) => {
        const { data } = await http.post('/api/auth/login', credentials);
        setUser(data.data);
    }, [setUser]);

    // Máy chủ đăng nhập luôn tài khoản vừa tạo.
    const register = useCallback(async (values) => {
        const { data } = await http.post('/api/auth/register', values);
        setUser(data.data);
    }, [setUser]);

    const logout = useCallback(async () => {
        await http.post('/api/auth/logout');
        setState({ ...signedOut, loggedOut: true });
    }, []);

    const value = useMemo(
        () => ({ ...state, login, register, logout, refresh, setUser }),
        [state, login, register, logout, refresh, setUser],
    );

    return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
