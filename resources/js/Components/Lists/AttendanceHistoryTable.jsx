import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';

/** The activities a participant attended (their attendance history), newest first. */
export default function AttendanceHistoryTable({ list }) {
    return (
        <DataTable
            columns={[
                { key: 'title', label: 'Activity', render: (entry) => <StackedCell primary={entry.title} secondary={entry.location ?? 'No location'} /> },
                { key: 'time_in', label: 'Time In', render: (entry) => <StackedCell primary={entry.check_in_day ?? '—'} secondary={entry.check_in_time} /> },
                {
                    key: 'time_out',
                    label: 'Time Out',
                    render: (entry) =>
                        entry.check_out_time ? <StackedCell primary={entry.check_out_day} secondary={entry.check_out_time} /> : <StackedCell secondary="No time out" />,
                },
                { key: 'status', label: 'Status', render: (entry) => <StatusChip status={entry.status} /> },
                {
                    key: 'actions',
                    label: 'Actions',
                    align: 'right',
                    render: (entry) => <RowActions actions={[{ label: 'View activity', icon: 'eye', href: route('participant.activities.show', entry.activity_id) }]} />,
                },
            ]}
            rows={list}
            searchPlaceholder="Search activities..."
            empty="No attendance yet. Scan an activity's QR code to check in."
        />
    );
}
