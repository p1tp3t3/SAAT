import DataTable from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';

/**
 * A participant's attendance history (participant analytics).
 */
export default function ParticipantHistoryTable({ list }) {
    return (
        <DataTable
            rows={list}
            empty="No attendance history available."
            columns={[
                { key: 'activity_title', label: 'Activity', cellSx: { fontWeight: 500 } },
                { key: 'date', label: 'Date' },
                { key: 'time_in', label: 'Time In' },
                { key: 'time_out', label: 'Time Out' },
                { key: 'status', label: 'Status', render: (row) => (row.status ? <StatusChip status={row.status} /> : '—') },
                { key: 'distance', label: 'Distance' },
            ]}
        />
    );
}
