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
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import { useEffect, useState } from 'react';

/** Seconds between refreshes while the activity is running. */
const LIVE_REFRESH = 10;

/**
 * Program Head: one activity's attendance for their students (present / absent / waiting).
 * Refreshes itself while the activity is active. Clicking a card lists its students (with several days, the cards count each
 * day: a student can be in both Present and Absent).
 */
export default function Activity({ programs, selectedProgram, activity, stats, roster }) {
    const live = activity.status === 'active';
    const query = selectedProgram ? { program: selectedProgram } : {};

    const [view, setView] = useState(null);
    const shown = { present: (student) => student.attended, absent: (student) => student.missing }[view];
    const cards = [
        { key: 'expected', label: 'Expected', value: stats.expected, icon: 'group', description: 'Students this activity is open to' },
        { key: 'present', label: 'Present', value: stats.present, icon: 'checkCircle', description: 'Checked in' },
        {
            key: 'absent',
            label: stats.ended ? 'Absent' : 'Not Yet In',
            value: stats.ended ? stats.absent : Math.max(0, stats.expected - stats.present),
            icon: 'x',
            description: stats.ended ? 'Did not attend' : 'Have not checked in yet',
        },
        {
            key: 'rate',
            label: 'Attendance Rate',
            value: stats.ended ? pct(stats.attendance_rate) : pct(stats.expected ? (stats.present / stats.expected) * 100 : null),
            icon: 'chart',
            description: stats.ended ? 'Expected students who attended' : 'Checked in so far',
        },
    ];
    const card = cards.find((item) => item.key === view);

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
                        <GenerateReportButton routeName="reports.activities.generate" params={activity.id} />
                        <BackButton href={route('program-head.attendance', query)} />
                    </Stack>
                }
            />

            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                {cards.map(({ key, ...item }) => (
                    <StatCard key={key} {...item} selected={view === key} onClick={() => setView(view === key ? null : key)} />
                ))}
            </Box>

            <ProgramRosterTable
                key={view ?? 'all'}
                list={shown ? roster.filter(shown) : roster}
                title={shown ? `Students · ${card.label}` : 'Students'}
                action={
                    shown && (
                        <Button size="small" onClick={() => setView(null)}>
                            Show all
                        </Button>
                    )
                }
                {...(shown ? { empty: 'No students.' } : {})}
                sx={{ mt: 4 }}
            />
        </>
    );
}
