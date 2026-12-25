import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';

/** The activities a student can join, with their status and whether the student attended (with their Time In and Time Out). */
export default function StudentActivityTable({ list }) {
    return (
        <DataTable
            columns={[
                {
                    key: 'title',
                    label: 'Activity',
                    render: (activity) => <StackedCell primary={activity.title} secondary={[activity.schedule_title, activity.location].filter(Boolean).join(' · ')} />,
                },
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
                        // several days: how many of the days held so far they attended
                        activity.my_days ? (
                            activity.my_days.held ? (
                                <StatusChip
                                    label={`${activity.my_days.attended} of ${activity.my_days.held} attended`}
                                    tone={activity.my_days.attended === activity.my_days.held ? 'success' : activity.my_days.attended ? 'warning' : 'error'}
                                />
                            ) : (
                                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                    —
                                </Typography>
                            )
                        ) : activity.my_status ? (
                            <Box>
                                <StatusChip status={activity.my_status} />
                                {/* their Time In and Time Out */}
                                {activity.my_time_in && (
                                    <Typography variant="caption" sx={{ display: 'block', mt: 0.5, color: 'text.secondary', whiteSpace: 'nowrap' }}>
                                        In {activity.my_time_in} · Out {activity.my_time_out ?? '—'}
                                    </Typography>
                                )}
                            </Box>
                        ) : (
                            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                {activity.status === 'completed' ? 'Missed' : '—'}
                            </Typography>
                        ),
                },
                {
                    key: 'actions',
                    label: 'Actions',
                    render: (activity) => <RowActions actions={[{ label: 'View', icon: 'eye', href: route('student.activities.show', activity.id) }]} />,
                },
            ]}
            rows={list}
            stackBelow="md"
            searchPlaceholder="Search activities..."
            empty="No activities yet. Check back soon for upcoming events."
        />
    );
}
