import { useEffect } from 'react';
import Brand from './Brand';

/** Khung chung cho các trang đăng nhập, quên và đặt lại mật khẩu. */
export default function AuthCard({ title, children }) {
    useEffect(() => {
        document.title = `${title} · FitCore`;
    }, [title]);

    return (
        <main className="fc-guest d-flex align-items-center justify-content-center p-3">
            <div className="fc-auth">
                <div className="text-center text-white mb-4">
                    <p className="display-5 mb-1"><Brand /></p>
                    <p className="small fc-slogan mb-0">Train smarter. Live stronger.</p>
                </div>
                <section className="card">
                    <div className="card-body p-4">
                        <h1 className="h5 mb-3">{title}</h1>
                        {children}
                    </div>
                </section>
            </div>
        </main>
    );
}
