import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { useNotice } from '@/Components/Others/NoticeProvider';
import { activityService } from '@/Services/Activity/ActivityService';
import { targetLabel } from '@/utils/format';
import { Link, router } from '@inertiajs/react';
import MuiLink from '@mui/material/Link';

/**
 * Activity list (admin / activity organizer). archived: the archived activities, which can be viewed and restored.
 * showAttended: the Attended column (not for administrators, who do not see attendance).
 */
export default function ActivityTable({ list, onEdit, onDelete, title, action, filter, archived = false, showAttended = true }) {
    const notify = useNotice();

    const restore = async (activity) => {
        try {
            const data = await activityService.restore(activity.id);
            notify(data.message);
            router.reload({ preserveScroll: true });
        } catch (error) {
            notify(error.message, 'error');
        }
    };

    return (
        <DataTable
            filter={filter}
            title={title}
            action={action}
            columns={[
                { key: 'title', label: 'Activity', render: (activity) => <StackedCell primary={activity.title} secondary={activity.organizer?.name} /> },
                { key: 'target', label: 'Target', render: targetLabel },
                { key: 'start', label: 'Start', render: (activity) => <StackedCell primary={activity.start_day} secondary={activity.start_time} /> },
                {
                    key: 'end',
                    label: 'End',
                    render: (activity) => (activity.end_day ? <StackedCell primary={activity.end_day} secondary={activity.end_time} /> : <StackedCell secondary="No end time" />),
                },
                ...(showAttended ? [{ key: 'attendances_count', label: 'Attended', align: 'center' }] : []),
                { key: 'status', label: 'Status', render: (activity) => <StatusChip status={activity.status} /> },
                {
                    key: 'actions',
                    label: 'Actions',
                    align: 'right',
                    render: (activity) => (
                        <RowActions
                            actions={
                                !activity.can_manage
                                    ? [{ label: 'View', icon: 'eye', href: route('admin.activities.show', activity.id) }]
                                    : archived
                                      ? [
                                            { label: 'View', icon: 'eye', href: route('admin.activities.show', activity.id) },
                                            { label: 'Restore', icon: 'restore', onClick: () => restore(activity) },
                                        ]
                                      : [
                                            { label: 'View', icon: 'eye', href: route('admin.activities.show', activity.id) },
                                            { label: 'Edit', icon: 'pencil', onClick: () => onEdit(activity) },
                                            // archived instead of deleted when it has attendance records: an archive button, not a red delete
                                            archives(activity)
                                                ? { label: 'Archive', icon: 'archive', onClick: () => onDelete(activity) }
                                                : { label: 'Delete', icon: 'trash', danger: true, onClick: () => onDelete(activity) },
                                        ]
                            }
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
                        <MuiLink component={Link} href={route('admin.activities.create')}>
                            Create one now
                        </MuiLink>
                    </>
                )
            }
        />
    );
}

/** Archived instead of deleted: the activity has attendance records (they are kept). */
const archives = (activity) => Number(activity.attendances_count ?? 0) > 0;
