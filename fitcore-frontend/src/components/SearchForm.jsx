import { useState } from 'react';
import { Button, Form } from 'react-bootstrap';

export default function SearchForm({ label, placeholder, initial = '', onSearch }) {
    const [value, setValue] = useState(initial);

    const submit = (event) => {
        event.preventDefault();
        onSearch(value.trim());
    };

    return (
        <form onSubmit={submit} className="d-flex gap-2" role="search">
            <Form.Control type="search" placeholder={placeholder} aria-label={label} value={value} onChange={(event) => setValue(event.target.value)} />
            <Button type="submit" variant="outline-secondary">Tìm</Button>
        </form>
    );
}
