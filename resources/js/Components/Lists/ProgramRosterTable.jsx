import DataTable, { StackedCell, idNumberColumn } from '@/Components/Lists/DataTable';
import kioskColumn from '@/Components/Lists/kioskColumn';
import StatusChip from '@/Components/Others/StatusChip';

/** Program Head: an activity's students of their programs (present / absent / waiting) with their times; with several days, for the day shown. */
export default function ProgramRosterTable({ list, ...props }) {
    const severalDays = list.some((student) => student.day);

    return (
        <DataTable
            title="Students"
            columns={[
                idNumberColumn(),
                { key: 'name', label: 'Student', render: (student) => <StackedCell primary={student.name} secondary={student.email} /> },
                { key: 'program', label: 'Program', render: (student) => student.program ?? '—' },
                ...(severalDays ? [{ key: 'day', label: 'Day', render: (student) => student.day ?? '—' }] : []),
                { key: 'status', label: 'Status', render: (student) => <StatusChip status={student.status} tone={student.status === 'waiting' ? 'info' : undefined} /> },
                { key: 'time_in', label: 'Time In', render: (student) => student.time_in ?? '—' },
                { key: 'time_out', label: 'Time Out', render: (student) => student.time_out ?? '—' },
                kioskColumn,
                ...(severalDays ? [{ key: 'days_attended', label: 'Days Attended' }] : []),
            ]}
            rows={list}
            searchPlaceholder="Search students..."
            empty="No students of these programs can attend this activity."
            pageSize={25}
            {...props}
        />
    );
}
