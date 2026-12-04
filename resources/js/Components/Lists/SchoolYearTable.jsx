import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';

const phaseChip = {
    current: { label: 'Current', tone: 'success' },
    upcoming: { label: 'Upcoming', tone: 'info' },
    ended: { label: 'Ended', tone: 'secondary' },
};

/** The school years with their semesters and enrollments. onEdit(year) edits a year's semester dates. */
export default function SchoolYearTable({ list, onEdit }) {
    return (
        <DataTable
            columns={[
                { key: 'name', label: 'School Year', render: (year) => <StackedCell primary={`SY ${year.name}`} secondary={year.dates} /> },
                {
                    key: 'first',
                    label: '1st Semester',
                    render: (year) => <StackedCell primary={year.first?.dates ?? '—'} secondary={year.first ? `${year.first.enrolled} enrolled` : null} />,
                },
                {
                    key: 'second',
                    label: '2nd Semester',
                    render: (year) => <StackedCell primary={year.second?.dates ?? '—'} secondary={year.second ? `${year.second.enrolled} enrolled` : null} />,
                },
                { key: 'enrolled', label: 'Enrollments', align: 'center' },
                {
                    key: 'phase',
                    label: 'Status',
                    render: (year) => (
                        <StatusChip label={year.phase === 'current' ? `Current · ${year.current_semester}` : phaseChip[year.phase].label} tone={phaseChip[year.phase].tone} />
                    ),
                },
                {
                    key: 'actions',
                    label: 'Actions',
                    align: 'right',
                    render: (year) => <RowActions actions={[{ label: 'Edit semester dates', icon: 'pencil', onClick: () => onEdit(year), hidden: !year.editable }]} />,
                },
            ]}
            rows={list}
            searchPlaceholder="Search school years..."
            empty="No school years yet."
        />
    );
}
