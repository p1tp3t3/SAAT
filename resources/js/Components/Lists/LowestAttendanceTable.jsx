import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { pct } from '@/utils/format';
import { riskOf } from '@/utils/predictions';

/** The students with the lowest attendance, with their predicted risk. studentHref(student) links to a student's analytics. */
export default function LowestAttendanceTable({ list, predictions = [], studentHref, ...props }) {
    const byUser = Object.fromEntries(predictions.map((prediction) => [prediction.user_id, prediction]));
    const studentRisk = (student) => riskOf(byUser[student.id]);

    return (
        <DataTable
            title="Lowest Attendance"
            columns={[
                {
                    key: 'name',
                    label: 'Student',
                    render: (student) => <StackedCell primary={student.name} secondary={[student.program, student.year_level].filter(Boolean).join(' · ')} />,
                },
                { key: 'attendance_rate', label: 'Rate', align: 'center', render: (student) => pct(student.attendance_rate) },
                { key: 'missed', label: 'Missed', align: 'center' },
                {
                    key: 'risk',
                    label: 'Risk',
                    render: (student) => (studentRisk(student) ? <StatusChip status={studentRisk(student)} /> : '—'),
                },
                {
                    key: 'actions',
                    label: 'Actions',
                    align: 'right',
                    render: (student) => <RowActions actions={[{ label: 'Analytics', icon: 'chart', href: studentHref(student) }]} />,
                },
            ]}
            rows={list}
            searchable={false}
            paginated={false}
            empty="No attendance data yet."
            {...props}
        />
    );
}
