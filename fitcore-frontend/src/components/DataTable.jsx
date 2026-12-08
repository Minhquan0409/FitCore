import { Table } from 'react-bootstrap';
import { EmptyState } from './States';

export default function DataTable({ headers, rows, renderRow, emptyMessage }) {
    if (rows.length === 0) {
        return <EmptyState message={emptyMessage} />;
    }

    return (
        <Table responsive hover className="align-middle mb-0">
            <thead>
                <tr>
                    {headers.map((header) => (
                        <th key={header} scope="col" className="text-nowrap">{header}</th>
                    ))}
                </tr>
            </thead>
            <tbody>{rows.map(renderRow)}</tbody>
        </Table>
    );
}
