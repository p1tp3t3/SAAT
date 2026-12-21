import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import { useRestoreSeries } from '@/Components/Modals/ActivityModals';
import StatusChip from '@/Components/Others/StatusChip';
import MuiLink from '@mui/material/Link';

/**
 * The reusable activities (ActivitySeriesResource), each with its schedule running now, else the next or the last one.
 * archived: the archived ones, which can be viewed and restored. showAttended: the Attended column (not for administrators, who see no attendance; "—" for an activity whose attendance one does not see).
 * onAction: { type: 'archive' | 'delete', series }; onCreate: opens the create form.
 */
export default function ActivityTable({ list, onAction, onCreate, filter, archived = false, showAttended = true }) {
    const restore = useRestoreSeries();
    const open = (series) => route('admin.activities.series.show', series.id);

    return (
        <DataTable
            filter={filter}
            columns={[
                { key: 'activity_number', label: 'Activity No.', cellSx: { whiteSpace: 'nowrap' } },
                {
                    key: 'title',
                    label: 'Activity',
                    render: (series) => <StackedCell primary={series.title} secondary={series.organizer?.name} />,
                },
                { key: 'schedules_count', label: 'Schedules' },
                {
                    key: 'schedule',
                    label: 'Current Schedule',
                    sortValue: (series) => series.schedule?.start_iso ?? '',
                    render: (series) =>
                        series.schedule ? <StackedCell primary={series.schedule.title} secondary={`${series.schedule.schedule_no} · ${series.schedule.dates}`} /> : 'None yet',
                },
                ...(showAttended ? [{ key: 'attendances_count', label: 'Attended', render: (row) => row.attendances_count ?? '—' }] : []),
                {
                    key: 'status',
                    label: 'Status',
                    sortValue: (series) => series.schedule?.status ?? '',
                    render: (series) => (series.schedule ? <StatusChip status={series.schedule.status} /> : '—'),
                },
                {
                    key: 'actions',
                    label: 'Actions',
                    render: (series) => (
                        <RowActions
                            actions={[
                                { label: 'View', icon: 'eye', href: open(series) },
                                { label: 'New Schedule', icon: 'plus', href: `${open(series)}?new=1`, hidden: !series.can_manage || archived },
                                { label: 'Restore', icon: 'restore', onClick: () => restore(series.id), hidden: !series.can_manage || !archived },
                                // one or the other: with attendance records it is archived, without it is deleted
                                {
                                    label: 'Archive',
                                    icon: 'archive',
                                    onClick: () => onAction({ type: 'archive', series }),
                                    hidden: !series.can_manage || archived || series.attendances_count === 0,
                                },
                                {
                                    label: 'Delete',
                                    icon: 'trash',
                                    danger: true,
                                    onClick: () => onAction({ type: 'delete', series }),
                                    hidden: !series.can_manage || archived || series.attendances_count > 0,
                                },
                            ]}
                        />
                    ),
                },
            ]}
            rows={list}
            searchPlaceholder="Search activities..."
            empty={
                archived ? (
                    'No archived activities.'
                ) : (
                    <>
                        No activities found.{' '}
                        <MuiLink component="button" type="button" onClick={onCreate} sx={{ verticalAlign: 'baseline' }}>
                            Create one now
                        </MuiLink>
                    </>
                )
            }
        />
    );
}
