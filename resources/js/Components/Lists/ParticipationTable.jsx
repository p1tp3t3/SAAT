import RowActions from '@/Components/Buttons/RowActions';
import DataTable from '@/Components/Lists/DataTable';
import { pct } from '@/utils/format';

/**
 * Participation report. With showAnalytics (activity managers) each student links to their analytics.
 */
export default function ParticipationTable({ list, empty, showAnalytics = false }) {
    return (
        <DataTable
            rows={list}
            searchPlaceholder="Search participants..."
            empty={empty}
            columns={[
                { key: 'name', label: 'User', cellSx: { fontWeight: 500 } },
                { key: 'email', label: 'Email' },
                { key: 'attendances_count', label: 'Activities Attended', align: 'center' },
                { key: 'rate', label: 'Attendance Rate', align: 'center', render: (user) => pct(user.attendance_rate) },
                ...(showAnalytics
                    ? [
                          {
                              key: 'actions',
                              label: 'Actions',
                              align: 'right',
                              render: (user) => <RowActions actions={[{ label: 'Analytics', icon: 'chart', href: route('admin.participants.analytics', user.id) }]} />,
                          },
                      ]
                    : []),
            ]}
        />
    );
}
