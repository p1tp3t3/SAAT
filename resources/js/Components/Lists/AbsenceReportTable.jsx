import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';

/** Attendance report, the Absent card: each participant who did not attend an activity (on a day) that was for them. */
export default function AbsenceReportTable({ list, ...props }) {
    return (
        <DataTable
            rows={list}
            searchPlaceholder="Search absences..."
            columns={[
                { key: 'activity', label: 'Activity', render: (row) => <StackedCell primary={row.activity} secondary={row.activity_number} /> },
                { key: 'participant', label: 'Participant', render: (row) => <StackedCell primary={row.participant} secondary={row.id_number} /> },
                { key: 'program', label: 'Program' },
                { key: 'date', label: 'Date', sortValue: (row) => row.date_iso, render: (row) => <StackedCell primary={row.date} secondary={row.day} /> },
                { key: 'time', label: 'Time', sortValue: (row) => row.date_iso.slice(11, 16), cellSx: { whiteSpace: 'nowrap' } },
                { key: 'status', label: 'Status', sortable: false, render: () => <StatusChip status="absent" /> },
            ]}
            {...props}
        />
    );
}
