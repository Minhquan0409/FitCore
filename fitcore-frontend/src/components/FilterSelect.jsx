import { Form } from 'react-bootstrap';

export default function FilterSelect({ label, allLabel, value, options = [], onChange }) {
    return (
        <Form.Select aria-label={label} value={value} onChange={(event) => onChange(event.target.value)}>
            <option value="">{allLabel}</option>
            {options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </Form.Select>
    );
}
