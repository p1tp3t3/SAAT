import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell, idNumberColumn } from '@/Components/Lists/DataTable';
import RollingAverage from '@/Components/Others/RollingAverage';

/** The students with the lowest attendance. studentHref(student) links to a student's analytics. */
export default function LowestAttendanceTable({ list, studentHref, ...props }) {
    return (
        <DataTable
            title="Lowest Attendance"
            columns={[
                idNumberColumn(),
                {
                    key: 'name',
                    label: 'Student',
                    render: (student) => <StackedCell primary={student.name} secondary={[student.program, student.year_level].filter(Boolean).join(' · ')} />,
                },
                { key: 'attendance_rate', label: 'Rate', render: (student) => <RollingAverage value={student.attendance_rate} /> },
                { key: 'missed', label: 'Missed' },
                {
                    key: 'actions',
                    label: 'Actions',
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
