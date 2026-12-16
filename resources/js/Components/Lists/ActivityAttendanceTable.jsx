import DataTable, { idNumberColumn } from '@/Components/Lists/DataTable';
import kioskColumn from '@/Components/Lists/kioskColumn';
import StatusChip from '@/Components/Others/StatusChip';

/**
 * Per-participant attendance on the activity analytics page.
 */
export default function ActivityAttendanceTable({ list }) {
    return (
        <DataTable
            sx={{ mt: 3 }}
            rows={list}
            empty="No attendance data available."
            columns={[
                idNumberColumn(),
                { key: 'participant', label: 'Participant', cellSx: { fontWeight: 500 } },
                { key: 'program', label: 'Program' },
                { key: 'time_in', label: 'Time In' },
                { key: 'time_out', label: 'Time Out' },
                kioskColumn,
                { key: 'status', label: 'Status', render: (row) => (row.status ? <StatusChip status={row.status} /> : '—') },
                { key: 'distance', label: 'Distance' },
            ]}
        />
    );
}
