import DataTable from '@/Components/Lists/DataTable';

/**
 * Rows that failed a bulk user import.
 */
export default function ImportErrorTable({ list }) {
    return (
        <DataTable
            bare
            size="small"
            sx={{ mt: 2 }}
            getRowKey={(error) => `${error.row}-${error.email}`}
            rows={list}
            columns={[
                { key: 'row', label: 'Row', width: 64 },
                { key: 'email', label: 'Email', render: (error) => error.email || '—' },
                { key: 'reason', label: 'Reason' },
            ]}
        />
    );
}
