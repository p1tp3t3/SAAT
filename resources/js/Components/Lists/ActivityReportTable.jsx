import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { pct } from '@/utils/format';

/**
 * Activities report. Participants are counted once; the rate is of their check-ins on every day (shown under it for several days).
 */
export default function ActivityReportTable({ list, ...props }) {
    return (
        <DataTable
            rows={list}
            searchPlaceholder="Search activities..."
            columns={[
                { key: 'title', label: 'Title', render: (activity) => <StackedCell primary={activity.title} secondary={activity.activity_number} /> },
                { key: 'organizer', label: 'Activity Organizer' },
                { key: 'status', label: 'Status', render: (activity) => <StatusChip status={activity.status} /> },
                { key: 'expected', label: 'No. of Expected Participants' },
                { key: 'attendances_count', label: 'No. of Attended Participants' },
                { key: 'rate', label: 'Rate', render: (activity) => <StackedCell primary={pct(activity.attendance_rate)} secondary={activity.check_ins} /> },
                {
                    key: 'actions',
                    label: 'Actions',
                    render: (activity) => <RowActions actions={[{ label: 'View', icon: 'eye', href: route('admin.activities.show', activity.id) }]} />,
                },
            ]}
            {...props}
        />
    );
}
