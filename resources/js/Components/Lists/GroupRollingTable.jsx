import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import RollingAverage from '@/Components/Others/RollingAverage';
import StatusChip from '@/Components/Others/StatusChip';
import { ucfirst } from '@/utils/format';

const trendIcon = (trend) => (trend === 'improving' ? '↑' : trend === 'declining' ? '↓' : '→');

/**
 * The rolling average of each group of students, a program or a year level (ProgramAttendanceService::groupRollingAverages):
 * their attendance rate at their last activities, averaged, with the trend and the alert, and their overall attendance rate
 * (attendance_rate, when given).
 */
export default function GroupRollingTable({ list, title, groupLabel, ...props }) {
    return (
        <DataTable
            title={title}
            columns={[
                {
                    key: 'label',
                    label: groupLabel,
                    render: (group) => <StackedCell primary={group.label} secondary={`${group.students} students · last ${group.activities_analyzed} activities`} />,
                },
                { key: 'rate', label: 'Overall Rate', render: (group) => <RollingAverage value={group.attendance_rate} threshold={group.threshold} /> },
                { key: 'rolling', label: 'Rolling Avg', render: (group) => <RollingAverage value={group.rolling_attendance} threshold={group.threshold} /> },
                { key: 'trend', label: 'Trend', render: (group) => (group.trend ? `${trendIcon(group.trend)} ${ucfirst(group.trend)}` : 'N/A') },
                {
                    key: 'alert',
                    label: 'Alert',
                    render: (group) =>
                        group.below_threshold ? (
                            <StatusChip label={`Below ${Math.round(group.threshold)}%`} tone="error" />
                        ) : group.trend === 'declining' ? (
                            <StatusChip label="Declining" tone="warning" />
                        ) : (
                            '—'
                        ),
                },
            ]}
            rows={list}
            getRowKey={(group) => group.label}
            searchable={false}
            paginated={false}
            empty="No attendance data yet."
            {...props}
        />
    );
}
