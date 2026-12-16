import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import { pct } from '@/utils/format';

/** Attendance report, the Rate card: what the rate is made of, by activity (a participant counts once on each day). */
export default function AttendanceRateTable({ list, ...props }) {
    return (
        <DataTable
            rows={list}
            searchPlaceholder="Search activities..."
            columns={[
                { key: 'activity', label: 'Activity', render: (row) => <StackedCell primary={row.activity} secondary={row.activity_number} /> },
                { key: 'expected', label: 'Expected' },
                { key: 'attended', label: 'Attended' },
                { key: 'late', label: 'Late' },
                { key: 'absent', label: 'Absent' },
                { key: 'attendance_rate', label: 'Rate', render: (row) => pct(row.attendance_rate), cellSx: { fontWeight: 600 } },
                {
                    key: 'actions',
                    label: 'Actions',
                    render: (row) => <RowActions actions={[{ label: 'View', icon: 'eye', href: route('admin.activities.show', row.id) }]} />,
                },
            ]}
            {...props}
        />
    );
}
