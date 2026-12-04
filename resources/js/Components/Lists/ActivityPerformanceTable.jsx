import DataTable from '@/Components/Lists/DataTable';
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
                { key: 'title', label: 'Activity', cellSx: { fontWeight: 500 } },
                { key: 'expected', label: 'Expected', align: 'center' },
                { key: 'attended', label: 'Attended', align: 'center' },
                { key: 'rate', label: 'Rate', align: 'center', cellSx: { fontWeight: 600 }, render: (item) => pct(item.attendance_rate) },
            ]}
        />
    );
}
