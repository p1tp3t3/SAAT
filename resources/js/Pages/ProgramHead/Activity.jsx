import ProgramRosterTable from '@/Components/Lists/ProgramRosterTable';
import BackButton from '@/Components/Buttons/BackButton';
import GenerateReportButton from '@/Components/Buttons/GenerateReportButton';
import StatCard from '@/Components/Cards/StatCard';
import { programLabel } from '@/Components/Inputs/ProgramPicker';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import { pct } from '@/utils/format';
import { router } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import { useEffect } from 'react';

/** Seconds between refreshes while the activity is running. */
const LIVE_REFRESH = 10;

/**
 * Program Head: one activity's attendance for their students (present / absent / waiting).
 * Refreshes itself while the activity is active.
 */
export default function Activity({ programs, selectedProgram, activity, stats, roster }) {
    const live = activity.status === 'active';
    const query = selectedProgram ? { program: selectedProgram } : {};

    useEffect(() => {
        if (!live) {
            return undefined;
        }
        const timer = setInterval(() => router.reload({ only: ['roster', 'stats', 'activity'] }), LIVE_REFRESH * 1000);
        return () => clearInterval(timer);
    }, [live]);

    return (
        <>
            <PageMeta title={activity.title} />
            <PageHeader
                title={activity.title}
                subtitle={[activity.start_display, activity.location, programLabel(programs, selectedProgram)].filter(Boolean).join(' · ')}
                action={
                    <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                        {live && <StatusChip label={`Live · updates every ${LIVE_REFRESH}s`} tone="success" />}
                        <StatusChip status={activity.status} />
                        <GenerateReportButton href={route('reports.activity.pdf', activity.id)} />
                        <BackButton href={route('program-head.attendance', query)} />
                    </Stack>
                }
            />

            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                <StatCard label="Expected" value={stats.expected} icon="group" description="Students this activity is open to" />
                <StatCard label="Present" value={stats.present} icon="checkCircle" description="Checked in" />
                <StatCard
                    label={stats.ended ? 'Absent' : 'Not Yet In'}
                    value={stats.ended ? stats.absent : Math.max(0, stats.expected - stats.present)}
                    icon="x"
                    description={stats.ended ? 'Did not attend' : 'Have not checked in yet'}
                />
                <StatCard
                    label="Attendance Rate"
                    value={stats.ended ? pct(stats.attendance_rate) : pct(stats.expected ? (stats.present / stats.expected) * 100 : null)}
                    icon="chart"
                    description={stats.ended ? 'Expected students who attended' : 'Checked in so far'}
                />
            </Box>

            <ProgramRosterTable list={roster} sx={{ mt: 4 }} />
        </>
    );
}
