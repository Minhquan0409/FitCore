import { Link, NavLink } from 'react-router';
import { useAuth } from '../auth/AuthContext';
import { navigationFor } from '../lib/navigation';
import Brand from './Brand';

export default function Sidebar({ onNavigate }) {
    const { user } = useAuth();
    const visible = navigationFor(user?.role.value);

    return (
        <aside className="fc-sidebar p-3" aria-label="Menu chính">
            <Link to="/" className="d-block fs-4 text-white text-decoration-none text-center mb-4">
                <Brand />
            </Link>
            <nav className="nav nav-pills flex-column gap-1">
                {visible.map((item) => (
                    <NavLink key={item.to} to={item.to} end={item.to === '/'} className="nav-link" title={item.label} onClick={onNavigate}>
                        <i className={`bi bi-${item.icon}`} aria-hidden="true" />
                        <span className="fc-label">{item.label}</span>
                    </NavLink>
                ))}
            </nav>
        </aside>
    );
}
