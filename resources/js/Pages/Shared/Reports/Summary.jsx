import StatCard from '@/Components/Cards/StatCard';
import ReportFilterBar from '@/Components/Forms/ReportFilterBar';
import RollingAverageTable from '@/Components/Lists/RollingAverageTable';
import ValueList from '@/Components/Lists/ValueList';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import { belowThreshold, alertThreshold } from '@/utils/rollingAverage';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';

/**
 * Reports overview: totals, the rolling average analysis of the students, recent and top activities, in the period
 * and for the program picked in the filter bar.
 */
export default function Summary({ totals, recentActivities, topActivities, analyses, rollingWindow, programs, filters, ...term }) {
    // the reports of the page's role: a program head's or an activity organizer's
    const reports = route().current('program-head.*') ? 'program-head.reports' : 'organizer.reports';
    const analyzed = analyses.length;
    return (
        <>
            <PageMeta title="Reports - Summary" />
            <PageHeader title="Reports - Summary" subtitle="System statistics and analytics" />

            <ReportFilterBar savedType="students" {...term} programs={programs} selectedProgram={filters.program_id ?? null} />

            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                <StatCard
                    label="Activities"
                    value={totals.activities}
                    icon="calendar"
                    description={`All activities (${totals.schedules} schedules)`}
                    href={route(`${reports}.activities`)}
                />
                <StatCard label="Active" value={totals.active} icon="play" description="Schedules running now" href={route(`${reports}.activities`, { status: 'active' })} />
                <StatCard label="Participations" value={totals.participations} icon="group" description="Check-ins (present)" href={route(`${reports}.attendance`)} />
                <StatCard label="Attendances" value={totals.attendances} icon="checkCircle" description="Time In records" href={route(`${reports}.attendance`)} />
            </Box>

            <RollingAverageTable
                list={analyses}
                title="Rolling Average Analysis"
                action={
                    <Stack direction="row" spacing={1} useFlexGap sx={{ flexWrap: 'wrap', alignItems: 'center' }}>
                        <StatusChip label={`${analyzed} analyzed`} tone="primary" />
                        <StatusChip label={`${belowThreshold(analyses).length} below ${alertThreshold(analyses)}%`} tone="error" />
                    </Stack>
                }
                note={`Each student's moving average attendance over their last ${rollingWindow} activities (missed activities count as absences; late counts as attended). It describes attendance so far, not academic performance.`}
                sx={{ mt: 4 }}
            />

            <Box sx={{ mt: 4, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: 'repeat(2, 1fr)' } }}>
                <ValueList
                    title="Recent Activities"
                    empty="No activities yet."
                    list={recentActivities.map((activity) => ({ key: activity.id, label: activity.title, value: activity.start }))}
                />
                <ValueList
                    title="Top Activities by Attendance"
                    empty="No attendance yet."
                    list={topActivities.map((activity) => ({ key: activity.id, label: activity.title, value: activity.attendances_count }))}
                />
            </Box>
        </>
    );
}
