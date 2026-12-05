import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { pct } from '@/utils/format';

/**
 * Program Head: activities open to their programs with how their students attended. query keeps the selected
 * program in the links; recent: the dashboard's shorter version (date under the title, no Absent column).
 */
export default function ProgramActivityTable({ list, query = {}, recent = false, ...props }) {
    return (
        <DataTable
            columns={[
                {
                    key: 'title',
                    label: 'Activity',
                    render: (activity) => (
                        <StackedCell
                            primary={activity.title}
                            secondary={recent ? `${activity.start_day} · ${activity.start_time}` : activity.organizer ? `by ${activity.organizer}` : activity.location}
                        />
                    ),
                },
                !recent && { key: 'start', label: 'Date', render: (activity) => <StackedCell primary={activity.start_day} secondary={activity.start_time} /> },
                { key: 'status', label: 'Status', render: (activity) => <StatusChip status={activity.status} /> },
                { key: 'expected', label: 'Expected', align: 'center' },
                { key: 'present', label: recent ? 'Attended' : 'Present', align: 'center' },
                !recent && { key: 'absent', label: 'Absent', align: 'center', render: (activity) => activity.absent ?? '—' },
                {
                    key: 'rate',
                    label: 'Rate',
                    align: 'center',
                    render: (activity) => (activity.ended ? pct(activity.attendance_rate) : recent ? 'In progress / upcoming' : '—'),
                },
                {
                    key: 'actions',
                    label: 'Actions',
                    align: 'right',
                    render: (activity) => (
                        <RowActions actions={[{ label: 'Monitor attendance', icon: 'eye', href: route('program-head.activity', { activity: activity.id, ...query }) }]} />
                    ),
                },
            ].filter(Boolean)}
            rows={list}
            searchPlaceholder="Search activities..."
            empty="No activities for these programs yet."
            {...props}
        />
    );
}
