import DataTable from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { pct } from '@/utils/format';
import { Link } from '@inertiajs/react';
import MuiLink from '@mui/material/Link';

/**
 * Activities report.
 */
export default function ActivityReportTable({ list, empty, filter }) {
    return (
        <DataTable
            filter={filter}
            rows={list}
            searchPlaceholder="Search activities..."
            empty={empty}
            columns={[
                {
                    key: 'title',
                    label: 'Title',
                    render: (activity) => (
                        <MuiLink sx={{ fontWeight: 500 }} component={Link} href={route('admin.activities.show', activity.id)} underline="hover">
                            {activity.title}
                        </MuiLink>
                    ),
                },
                { key: 'organizer', label: 'Activity Organizer' },
                { key: 'status', label: 'Status', render: (activity) => <StatusChip status={activity.status} /> },
                { key: 'expected', label: 'Expected Participants', align: 'center' },
                { key: 'attendances_count', label: 'Attendances', align: 'center' },
                { key: 'rate', label: 'Rate', align: 'center', cellSx: { fontWeight: 600 }, render: (activity) => pct(activity.attendance_rate) },
            ]}
        />
    );
}
