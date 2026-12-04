import RowActions from '@/Components/Buttons/RowActions';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { UserAvatar } from '@/Components/Others/UserMenu';
import { pct } from '@/utils/format';
import { riskOf } from '@/utils/predictions';
import Box from '@mui/material/Box';

/**
 * Participants with their attendance numbers and rolling-average risk (ProgramAttendanceService::studentRows).
 * analyticsHref(row) links to a participant's analytics; label names the first column.
 */
export default function StudentAttendanceTable({ list, analyticsHref, label = 'Student', empty, searchPlaceholder }) {
    return (
        <DataTable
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
                // the rolling-average risk (only with enough attendance history)
                { key: 'risk', label: 'Risk', render: (row) => (riskOf(row.prediction) ? <StatusChip status={riskOf(row.prediction)} /> : '—') },
                {
                    key: 'actions',
                    label: 'Actions',
                    align: 'right',
                    render: (row) => <RowActions actions={[{ label: 'Analytics', icon: 'chart', href: analyticsHref(row) }]} />,
                },
            ]}
            rows={list}
            searchPlaceholder={searchPlaceholder}
            empty={empty}
        />
    );
}
