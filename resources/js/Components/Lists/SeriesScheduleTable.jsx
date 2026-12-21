import RowActions from '@/Components/Buttons/RowActions';
import DataTable from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { targetLabel } from '@/utils/format';
import { datesOf } from '@/utils/schedule';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';

/**
 * The schedules of a reusable activity (ActivityResource): each time it is held, with its days. showAttended: the Attended column
 * (not for administrators); archived: they can only be viewed.
 */
export default function SeriesScheduleTable({ list, onEdit, onDelete, showAttended = true, archived = false, ...props }) {
    return (
        <DataTable
            title="Schedules"
            searchPlaceholder="Search schedules..."
            columns={[
                {
                    key: 'schedule_no',
                    label: 'Schedule No.',
                    cellSx: { whiteSpace: 'nowrap' },
                },
                {
                    key: 'schedule_title',
                    label: 'Title',
                    cellSx: { minWidth: 140 },
                    render: (activity) => (
                        <Typography variant="body2" sx={{ fontWeight: 600 }}>
                            {activity.schedule_title}
                        </Typography>
                    ),
                },
                {
                    key: 'days',
                    label: 'Days',
                    sortValue: (activity) => activity.start_iso ?? '',
                    render: (activity) =>
                        activity.schedule.map((day) => (
                            <Box key={day.slot} sx={{ display: 'flex', columnGap: 1.5, whiteSpace: 'nowrap', '& + &': { mt: 0.5 } }}>
                                <Typography variant="body2" sx={{ fontWeight: 600, minWidth: datesOf(activity.schedule).length < activity.schedule.length ? 112 : 44 }}>
                                    {day.label}
                                </Typography>
                                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                    {day.date_display} · {day.start_display} – {day.end_display}
                                </Typography>
                            </Box>
                        )),
                },
                { key: 'target', label: 'Target', render: targetLabel },
                ...(showAttended ? [{ key: 'attendances_count', label: 'Attended', render: (row) => row.attendances_count ?? '—' }] : []),
                { key: 'status', label: 'Status', render: (activity) => <StatusChip status={activity.status} /> },
                {
                    key: 'actions',
                    label: 'Actions',
                    render: (activity) => (
                        <RowActions
                            actions={[
                                { label: 'View', icon: 'eye', href: route('admin.activities.show', activity.id) },
                                { label: 'Edit', icon: 'pencil', onClick: () => onEdit(activity), hidden: !activity.can_manage || archived },
                                {
                                    label: 'Delete',
                                    icon: 'trash',
                                    danger: true,
                                    onClick: () => onDelete(activity),
                                    // one with attendance records is kept
                                    hidden: !activity.can_manage || archived || Number(activity.attendances_count ?? 0) > 0,
                                },
                            ]}
                        />
                    ),
                },
            ]}
            rows={list}
            empty="No schedules yet."
            {...props}
        />
    );
}
