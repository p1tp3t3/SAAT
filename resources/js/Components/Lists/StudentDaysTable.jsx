import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import kioskColumn from '@/Components/Lists/kioskColumn';
import StatusChip from '@/Components/Others/StatusChip';

/** A student's activity days that have ended, attended or missed (the cards of their Analytics). */
export default function StudentDaysTable({ list, ...props }) {
    return (
        <DataTable
            rows={list}
            searchPlaceholder="Search activities..."
            empty="No activities."
            columns={[
                { key: 'activity', label: 'Activity', render: (row) => <StackedCell primary={row.activity} secondary={row.activity_number} /> },
                { key: 'date', label: 'Date', sortValue: (row) => row.date_iso, render: (row) => <StackedCell primary={row.date} secondary={row.day} /> },
                { key: 'time_in', label: 'Time In', sortValue: (row) => row.time_in_iso ?? '', render: (row) => row.time_in ?? '—' },
                { key: 'time_out', label: 'Time Out', sortable: false, render: (row) => row.time_out ?? '—' },
                kioskColumn,
                { key: 'status', label: 'Status', render: (row) => <StatusChip status={row.status} /> },
            ]}
            {...props}
        />
    );
}
