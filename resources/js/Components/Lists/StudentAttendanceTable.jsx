import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import { UserAvatar } from '@/Components/Others/UserMenu';
import { pct } from '@/utils/format';
import Box from '@mui/material/Box';

/**
 * Participants with their attendance numbers (ProgramAttendanceService::studentRows).
 * Each row opens the student's profile (its About and Analytics tabs); label names the first column.
 */
export default function StudentAttendanceTable({ list, label = 'Student', empty, searchPlaceholder, filter }) {
    return (
        <DataTable
            filter={filter}
            columns={[
                {
                    key: 'name',
                    label,
                    render: (row) => (
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5 }}>
                            <UserAvatar user={row} size={34} />
                            <Box sx={{ minWidth: 0 }}>
                                <StackedCell primary={row.name} secondary={row.email} />
                            </Box>
                        </Box>
                    ),
                },
                { key: 'program', label: 'Program', render: (row) => <StackedCell primary={row.program ?? '—'} secondary={row.year_level} /> },
                { key: 'eligible', label: 'Eligible', align: 'center' },
                { key: 'attended', label: 'Attended', align: 'center' },
                { key: 'missed', label: 'Missed', align: 'center' },
                { key: 'attendance_rate', label: 'Rate', align: 'center', render: (row) => pct(row.attendance_rate) },
                {
                    key: 'actions',
                    label: 'Actions',
                    align: 'right',
                    render: (row) => <RowActions actions={[{ label: 'View Profile', icon: 'eye', href: route('students.profile', row.id) }]} />,
                },
            ]}
            rows={list}
            searchPlaceholder={searchPlaceholder}
            empty={empty}
        />
    );
}
