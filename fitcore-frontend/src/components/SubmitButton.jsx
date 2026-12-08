import { Button, Spinner } from 'react-bootstrap';

export default function SubmitButton({ loading, children, ...props }) {
    return (
        <Button type="submit" variant="primary" disabled={loading} {...props}>
            {loading && <Spinner animation="border" size="sm" className="me-2" aria-hidden="true" />}
            {children}
        </Button>
    );
}
