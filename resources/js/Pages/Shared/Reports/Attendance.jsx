import StatCard from '@/Components/Cards/StatCard';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import AbsenceReportTable from '@/Components/Lists/AbsenceReportTable';
import AttendanceRateTable from '@/Components/Lists/AttendanceRateTable';
import AttendanceReportTable from '@/Components/Lists/AttendanceReportTable';
import PhotoModal from '@/Components/Modals/PhotoModal';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { pct } from '@/utils/format';
import { useListOnDemand } from '@/Hooks/useListOnDemand';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import { useMemo, useState } from 'react';

/** The cards whose list is the attendance records: which of them. */
const RECORDS = {
    total: (row) => row.counted,
    attended: (row) => row.counted && ['present', 'late'].includes(row.status),
    late: (row) => row.counted && row.status === 'late',
};

/** The cards with a list of their own: its prop, sent by the server when the card is clicked. */
const OWN_LISTS = { absent: 'absences', rate: 'rates' };

/**
 * Reports - Attendance: the totals and the attendance records. Clicking a card shows what it counts in the table under the
 * cards (the records, the absences, or the rate of each activity); clicking it again shows every record.
 */
export default function Attendance({ attendances, absences, rates, activities, programs, summary, filters, isAdmin, ...term }) {
    const [photo, setPhoto] = useState(null);
    const [view, setView] = useState(null);

    const { rows, waiting } = useListOnDemand(OWN_LISTS[view] ?? null, { absent: absences, rate: rates }[view]);
    const records = useMemo(() => (RECORDS[view] ? attendances.filter(RECORDS[view]) : attendances), [attendances, view]);

    const cards = [
        { key: 'total', label: 'Total', value: summary.total_attendance, icon: 'checkCircle', description: 'Attendances in this range' },
        { key: 'attended', label: 'Attended', value: summary.present, icon: 'check', description: 'Checked in (on time or late)' },
        { key: 'late', label: 'Late', value: summary.late ?? 0, icon: 'clock', description: 'Timed in within 15 minutes after the start' },
        { key: 'absent', label: 'Absent', value: summary.absent, icon: 'x', description: 'No Time In within 15 minutes after the start' },
        { key: 'rate', label: 'Rate', value: pct(summary.attendance_rate), icon: 'chart', description: 'Expected participants who attended' },
    ];
    // the table of the card picked (key: its search, sort and page start over)
    const tableKey = view ?? 'all';
    const tableProps = {
        title: view === 'rate' ? 'Rate by Activity' : cards.find((card) => card.key === view)?.label,
        action: view && (
            <Button size="small" onClick={() => setView(null)}>
                Show all
            </Button>
        ),
    };

    return (
        <>
            <PageMeta title="Reports - Attendance" />
            <PageHeader title="Reports - Attendance" subtitle={`Attendance records for ${isAdmin ? 'all activities' : 'your activities'}`} />

            <Stack spacing={3}>
                <ReportFilterBar
                    savedType="attendance"
                    {...term}
                    activities={activities}
                    selectedActivity={filters.activity_id ?? null}
                    programs={programs}
                    selectedProgram={filters.program_id ?? null}
                />

                <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(5, minmax(0, 1fr))' } }}>
                    {cards.map(({ key, ...card }) => (
                        <StatCard key={key} {...card} selected={view === key} onClick={() => setView(view === key ? null : key)} />
                    ))}
                </Box>

                {view === 'absent' ? (
                    <AbsenceReportTable key={tableKey} list={rows} {...tableProps} empty="Nobody was absent." {...waiting} />
                ) : view === 'rate' ? (
                    <AttendanceRateTable key={tableKey} list={rows} {...tableProps} empty="No activity has ended yet." {...waiting} />
                ) : (
                    <AttendanceReportTable key={tableKey} list={records} onPhoto={setPhoto} {...tableProps} empty="No attendance records found for this scope." />
                )}
            </Stack>

            <PhotoModal photo={photo} onClose={() => setPhoto(null)} />
        </>
    );
}
