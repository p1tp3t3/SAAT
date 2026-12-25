import BackButton from '@/Components/Buttons/BackButton';
import GenerateReportButton from '@/Components/Buttons/GenerateReportButton';
import StatCard from '@/Components/Cards/StatCard';
import BarList from '@/Components/Charts/BarList';
import { useChartTheme } from '@/Components/Charts/chartSetup';
import ColumnChart from '@/Components/Charts/ColumnChart';
import PartDonut from '@/Components/Charts/PartDonut';
import ActivityAttendanceTable from '@/Components/Lists/ActivityAttendanceTable';
import ContentCard from '@/Components/Others/ContentCard';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { pct } from '@/utils/format';
import Box from '@mui/material/Box';
import Divider from '@mui/material/Divider';
import Typography from '@mui/material/Typography';

export default function Activity({ activity, summary, programBreakdown, yearLevelBreakdown = [], sectionBreakdown = [], days = [], checkInTimes = [], attendances }) {
    const colors = useChartTheme();

    const metrics = [
        ['Expected', summary.expected, 'users', 'Check-ins expected: each student it is for, on each day that has ended'],
        ['Attended', summary.attended, 'checkCircle', 'Check-ins on those days (on time or late)'],
        ['Attendance Rate', pct(summary.attendance_rate), 'chart', 'Attended out of expected'],
        ['Absent', summary.absent, 'x', 'Expected check-ins that did not happen'],
    ];

    const programRows = programBreakdown.map((item, index) => ({
        key: item.program ?? `none-${index}`,
        label: item.program ?? 'No program',
        value: item.attendance_rate,
        detail: `${item.attended} of ${item.expected} attended`,
    }));

    const yearLevelRows = yearLevelBreakdown.map((item) => ({
        key: item.year_level,
        label: item.year_level,
        value: item.attendance_rate,
        detail: `${item.attended} of ${item.expected} attended`,
    }));

    // (programs divided into sections only)
    const sectionRows = sectionBreakdown.map((item) => ({
        key: item.section,
        label: item.section,
        value: item.attendance_rate,
        detail: `${item.attended} of ${item.expected} attended`,
    }));
    // Check-in Times takes a whole row when the cards before it fill their rows
    const fullTimes = (1 + (sectionRows.length > 0) + (days.length > 1)) % 2 === 0;

    const dayBars = days.map((day) => ({
        key: day.slot,
        label: day.label,
        title: day.date_display,
        value: day.attendance_rate,
        detail: day.status === 'cancelled' ? 'Cancelled' : day.attendance_rate === null ? 'Not held yet' : `${day.attended} of ${day.expected} checked in`,
    }));

    const timeBars = checkInTimes.map((slot) => ({ key: slot.time, label: slot.label, value: slot.count, detail: '15-minute window' }));

    return (
        <>
            <PageMeta title={`${activity.title} - Analytics`} />
            <PageHeader
                title={`${activity.title} - Analytics`}
                action={
                    <>
                        <GenerateReportButton routeName="reports.activities.generate" params={activity.id} />
                        <BackButton href={route('activities.show', activity.id)} />
                    </>
                }
            />

            <Box sx={{ mb: 3, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, 1fr)', md: 'repeat(4, 1fr)' } }}>
                {metrics.map(([label, value, icon, description]) => (
                    <StatCard key={label} label={label} value={value} icon={icon} description={description} />
                ))}
            </Box>

            <Box sx={{ display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: 'repeat(2, 1fr)' } }}>
                <ContentCard title="Attendance Breakdown" subtitle="Students who checked in, out of those expected">
                    <PartDonut
                        ariaLabel="Attended and absent students"
                        center={{ value: pct(summary.attendance_rate), label: 'attendance rate' }}
                        empty="No students are expected at this activity."
                        parts={[
                            { key: 'attended', label: 'Attended', value: summary.attended, color: colors.primary },
                            { key: 'absent', label: 'Absent', value: summary.absent, color: colors.neutral },
                        ]}
                    />
                    <Divider sx={{ my: 2.5 }} />
                    <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(2, 1fr)', gap: 2 }}>
                        <Box>
                            <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                Average time stayed
                            </Typography>
                            <Typography sx={{ fontWeight: 700 }}>{summary.average_duration === null ? 'N/A' : `${summary.average_duration} min`}</Typography>
                        </Box>
                        <Box>
                            <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                Average distance from venue
                            </Typography>
                            <Typography sx={{ fontWeight: 700 }}>{summary.average_distance === null ? 'N/A' : `${summary.average_distance} m`}</Typography>
                        </Box>
                    </Box>
                </ContentCard>

                <ContentCard title="Attendance by Program" subtitle="Share of each program's students who checked in">
                    <BarList rows={programRows} labelWidth={96} empty="No program participation data available." />
                </ContentCard>
            </Box>

            {/* (with Attendance by Day: Check-in Times takes the whole row under them) */}
            <Box sx={{ mt: 3, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: 'repeat(2, 1fr)' } }}>
                <ContentCard title="Attendance by Year Level" subtitle="Share of each year level's students who checked in">
                    <BarList rows={yearLevelRows} labelWidth={110} empty="No year level participation data available." />
                </ContentCard>
                {sectionRows.length > 0 && (
                    <ContentCard title="Attendance by Section" subtitle="Share of each section's students who checked in">
                        <BarList rows={sectionRows} labelWidth={110} />
                    </ContentCard>
                )}
                {days.length > 1 && (
                    <ContentCard title="Attendance by Day" subtitle="Attendance rate on each day of the activity">
                        <ColumnChart bars={dayBars} percent valueLabel="Attendance rate" ariaLabel="Attendance rate by day" />
                    </ContentCard>
                )}
                <ContentCard title="Check-in Times" subtitle="Number of check-ins in each 15 minutes" sx={fullTimes ? { gridColumn: { lg: '1 / -1' } } : undefined}>
                    <ColumnChart bars={timeBars} valueLabel="Check-ins" ariaLabel="Check-ins by time of day" empty="No one has checked in yet." />
                </ContentCard>
            </Box>

            <Box sx={{ mt: 3 }}>
                <ActivityAttendanceTable list={attendances} />
            </Box>
        </>
    );
}
