import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import { pct } from '@/utils/format';

/**
 * Expected vs attended per activity (admin dashboard).
 */
export default function ActivityPerformanceTable({ list }) {
    return (
        <DataTable
            sx={{ mt: 4 }}
            title="Activities With Attendance Performance"
            rows={list}
            empty="No activity attendance data available."
            columns={[
                { key: 'title', label: 'Activity', render: (item) => <StackedCell primary={item.title} secondary={item.schedule} /> },
                { key: 'expected', label: 'Expected' },
                { key: 'attended', label: 'Attended' },
                { key: 'rate', label: 'Rate', cellSx: { fontWeight: 600 }, render: (item) => pct(item.attendance_rate) },
            ]}
        />
    );
}
