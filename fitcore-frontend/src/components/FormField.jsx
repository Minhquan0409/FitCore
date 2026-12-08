import { Form } from 'react-bootstrap';

/** Ô nhập, ô chọn (as="select") hoặc vùng văn bản (as="textarea") kèm lỗi từ máy chủ. */
export default function FormField({ name, label, error, children, ...props }) {
    const Control = props.as === 'select' ? Form.Select : Form.Control;
    const { as, ...rest } = props;

    return (
        <Form.Group className="mb-3" controlId={name}>
            <Form.Label>{label}</Form.Label>
            <Control name={name} isInvalid={Boolean(error)} {...rest} {...(as === 'textarea' ? { as } : {})}>
                {children}
            </Control>
            {error && <Form.Control.Feedback type="invalid">{error}</Form.Control.Feedback>}
        </Form.Group>
    );
}
