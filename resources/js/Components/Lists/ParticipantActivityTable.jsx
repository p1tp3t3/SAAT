import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import Typography from '@mui/material/Typography';

/** The activities a participant can join, with their status and whether the participant attended. */
export default function ParticipantActivityTable({ list }) {
    return (
        <DataTable
            columns={[
                { key: 'title', label: 'Activity', render: (activity) => <StackedCell primary={activity.title} secondary={activity.location} /> },
                { key: 'start', label: 'Start', render: (activity) => <StackedCell primary={activity.start_day} secondary={activity.start_time} /> },
                {
                    key: 'end',
                    label: 'End',
                    render: (activity) => (activity.end_day ? <StackedCell primary={activity.end_day} secondary={activity.end_time} /> : <StackedCell secondary="No end time" />),
                },
                { key: 'status', label: 'Status', render: (activity) => <StatusChip status={activity.status} /> },
                {
                    key: 'my_status',
                    label: 'My Attendance',
                    render: (activity) =>
                        activity.my_status ? (
                            <StatusChip status={activity.my_status} />
                        ) : (
                            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                {activity.status === 'completed' ? 'Missed' : '—'}
                            </Typography>
                        ),
                },
                {
                    key: 'actions',
                    label: 'Actions',
                    align: 'right',
                    render: (activity) => <RowActions actions={[{ label: 'View', icon: 'eye', href: route('participant.activities.show', activity.id) }]} />,
                },
            ]}
            rows={list}
            searchPlaceholder="Search activities..."
            empty="No activities yet. Check back soon for upcoming events."
        />
    );
}
