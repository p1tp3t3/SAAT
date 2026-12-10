import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { pct } from '@/utils/format';
import { router } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';

/**
 * Expected vs attended per schedule of an activity (activity organizer dashboard): the activity and its schedule, the
 * dates it takes place and how many of its days were held, then the attendance of the held days. A row opens the schedule.
 */
export default function ActivityPerformanceTable({ list }) {
    return (
        <DataTable
            sx={{ mt: 4 }}
            title="Activities With Attendance Performance"
            rows={list}
            empty="No activity attendance data available."
            rowProps={(item) => ({ sx: { cursor: 'pointer' }, onClick: () => router.visit(route('admin.activities.show', item.key)) })}
            columns={[
                {
                    key: 'title',
                    label: 'Activity',
                    render: (item) => (
                        <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                            <Box sx={{ minWidth: 0 }}>
                                <StackedCell primary={item.title} secondary={item.schedule} />
                            </Box>
                            {item.archived && <StatusChip status="archived" />}
                        </Stack>
                    ),
                },
                {
                    key: 'dates',
                    label: 'Date',
                    sortValue: (item) => item.first_date,
                    render: (item) => (
                        <StackedCell primary={item.dates ?? '—'} secondary={`${item.days_held} of ${item.days_total} ${item.days_total === 1 ? 'day' : 'days'} held`} />
                    ),
                },
                { key: 'expected', label: 'Expected' },
                { key: 'attended', label: 'Attended' },
                { key: 'absent', label: 'Absent' },
                { key: 'rate', label: 'Rate', cellSx: { fontWeight: 600 }, sortValue: (item) => item.attendance_rate, render: (item) => pct(item.attendance_rate) },
            ]}
        />
    );
}
