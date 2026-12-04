import StatCard from '@/Components/Cards/StatCard';
import AttendancePredictionTable from '@/Components/Lists/AttendancePredictionTable';
import ValueList from '@/Components/Lists/ValueList';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import ReportTabs from '@/Components/Others/ReportTabs';
import StatusChip from '@/Components/Others/StatusChip';
import { riskCounts } from '@/utils/predictions';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';

/**
 * Reports overview: totals, attendance predictions, recent and top activities.
 */
export default function Summary({ totals, recentActivities, topActivities, predictions, rollingWindow }) {
    const risk = riskCounts(predictions);
    return (
        <>
            <PageMeta title="Reports - Summary" />
            <PageHeader title="Reports" subtitle="System statistics and analytics" />
            <ReportTabs />

            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(5, minmax(0, 1fr))' } }}>
                <StatCard label="Activities" value={totals.activities} icon="calendar" description="All activities" />
                <StatCard label="Active" value={totals.active} icon="play" description="Activities running now" />
                <StatCard label="Users" value={totals.users} icon="users" description="All accounts" />
                <StatCard label="Participations" value={totals.participations} icon="group" description="Check-ins (present)" />
                <StatCard label="Attendances" value={totals.attendances} icon="checkCircle" description="Time In records" />
            </Box>

            <AttendancePredictionTable
                list={predictions}
                title="Attendance Prediction"
                action={
                    <Stack direction="row" spacing={1} useFlexGap sx={{ flexWrap: 'wrap', alignItems: 'center' }}>
                        <StatusChip label={`${risk.analyzed} analyzed`} tone="primary" />
                        <StatusChip label={`${risk.low} low`} tone="success" />
                        <StatusChip label={`${risk.moderate} moderate`} tone="warning" />
                        <StatusChip label={`${risk.high} high`} tone="error" />
                    </Stack>
                }
                note={`Estimates from each participant's last ${rollingWindow} activities (weighted rolling average adjusted by the trend; missed activities count as absences), not academic performance. Not a guaranteed outcome.`}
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
