import DataTable from '@/Components/Lists/DataTable';
import kioskColumn from '@/Components/Lists/kioskColumn';
import StatusChip from '@/Components/Others/StatusChip';

/**
 * A student's attendance log: each check-in they made (the activity, the day, Time In / Time Out, present or late).
 */
export default function ParticipantHistoryTable({ list, title }) {
    return (
        <DataTable
            title={title}
            rows={list}
            searchPlaceholder="Search activities..."
            empty="No check-ins yet."
            columns={[
                { key: 'activity_title', label: 'Activity', cellSx: { fontWeight: 500 } },
                { key: 'date', label: 'Date' },
                { key: 'time_in', label: 'Time In' },
                { key: 'time_out', label: 'Time Out' },
                kioskColumn,
                { key: 'status', label: 'Status', render: (row) => (row.status ? <StatusChip status={row.status} /> : '—') },
                { key: 'distance', label: 'Distance' },
            ]}
        />
    );
}
