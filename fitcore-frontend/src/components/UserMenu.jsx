import { useState } from 'react';
import { Dropdown } from 'react-bootstrap';
import { Link } from 'react-router';
import { parseError } from '../api/client';
import { useAuth } from '../auth/AuthContext';

export default function UserMenu() {
    const { user, logout } = useAuth();
    const [failure, setFailure] = useState(null);

    if (!user) {
        return null;
    }

    const signOut = async () => {
        setFailure(null);

        try {
            await logout();
        } catch (error) {
            setFailure(parseError(error).message);
        }
    };

    return (
        <div className="d-flex align-items-center gap-2 ms-auto">
            {failure && <span className="text-danger small" role="alert">{failure}</span>}
            <Dropdown align="end">
                <Dropdown.Toggle variant="outline-secondary" size="sm">
                    <i className="bi bi-person-circle me-1" aria-hidden="true" />
                    <span className="d-none d-sm-inline">{user.name}</span>
                    <span className="visually-hidden">Menu tài khoản</span>
                </Dropdown.Toggle>
                <Dropdown.Menu>
                    <Dropdown.Header>{user.name} · {user.role.label}</Dropdown.Header>
                    <Dropdown.Item as={Link} to="/profile">Hồ sơ cá nhân</Dropdown.Item>
                    <Dropdown.Divider />
                    <Dropdown.Item as="button" onClick={signOut}>Đăng xuất</Dropdown.Item>
                </Dropdown.Menu>
            </Dropdown>
        </div>
    );
}
