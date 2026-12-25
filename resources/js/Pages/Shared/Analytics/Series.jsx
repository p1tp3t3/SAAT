import BackButton from '@/Components/Buttons/BackButton';
import GenerateReportButton from '@/Components/Buttons/GenerateReportButton';
import RowActions from '@/Components/Buttons/RowActions';
import StatCard from '@/Components/Cards/StatCard';
import BarList from '@/Components/Charts/BarList';
import ColumnChart from '@/Components/Charts/ColumnChart';
import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import ContentCard from '@/Components/Others/ContentCard';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import StatusChip from '@/Components/Others/StatusChip';
import { pct } from '@/utils/format';
import Box from '@mui/material/Box';

/**
 * An activity's analytics across its schedules (AnalyticsController::series): the totals of their held days, each
 * schedule's attendance rate, each program's and each year level's, and a table of the schedules (each opens its own analytics).
 */
export default function Series({ series, summary, schedules, programs, yearLevels = [], sections = [] }) {
    const metrics = [
        ['Schedules Held', `${summary.held} of ${summary.schedules}`, 'calendar', 'Schedules with a day that has ended, of all its schedules'],
        ['Expected', summary.expected, 'users', 'Check-ins expected over the held days of every schedule'],
        ['Attended', summary.attended, 'checkCircle', 'Check-ins on those days (on time or late)'],
        ['Absent', summary.absent, 'x', 'Expected check-ins that did not happen'],
        ['Attendance Rate', pct(summary.attendance_rate), 'chart', 'Attended out of expected'],
    ];

    const scheduleBars = schedules.map((schedule) => ({
        key: schedule.id,
        label: schedule.title,
        title: schedule.dates,
        value: schedule.attendance_rate,
        detail: schedule.held ? `${schedule.attended} of ${schedule.expected} attended` : 'Not held yet',
    }));

    const programRows = programs.map((item) => ({
        key: item.program,
        label: item.program,
        value: item.attendance_rate,
        detail: `${item.attended} of ${item.expected} attended`,
    }));

    const yearLevelRows = yearLevels.map((item) => ({
        key: item.year_level,
        label: item.year_level,
        value: item.attendance_rate,
        detail: `${item.attended} of ${item.expected} attended`,
    }));

    // (programs divided into sections only)
    const sectionRows = sections.map((item) => ({
        key: item.section,
        label: item.section,
        value: item.attendance_rate,
        detail: `${item.attended} of ${item.expected} attended`,
    }));

    return (
        <>
            <PageMeta title={`${series.title} - Analytics`} />
            <PageHeader
                title={`${series.title} - Analytics`}
                action={
                    <>
                        <GenerateReportButton routeName="activities.series.analytics.generate" params={series.id} />
                        <BackButton href={route('activities.series.show', series.id)} />
                    </>
                }
            />

            <Box sx={{ mb: 3, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, 1fr)', md: 'repeat(5, 1fr)' } }}>
                {metrics.map(([label, value, icon, description]) => (
                    <StatCard key={label} label={label} value={value} icon={icon} description={description} />
                ))}
            </Box>

            <ContentCard title="Attendance by Schedule" subtitle="Attendance rate of each schedule, oldest first">
                <ColumnChart bars={scheduleBars} percent valueLabel="Attendance rate" ariaLabel="Attendance rate by schedule" empty="No schedules yet." />
            </ContentCard>

            <Box sx={{ mt: 3, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: 'repeat(2, 1fr)' } }}>
                <ContentCard title="Attendance by Program" subtitle="Share of each program's expected attendance, over all schedules">
                    <BarList rows={programRows} labelWidth={96} empty="No schedule has been held yet." />
                </ContentCard>
                <ContentCard title="Attendance by Year Level" subtitle="Share of each year level's expected attendance, over all schedules">
                    <BarList rows={yearLevelRows} labelWidth={110} empty="No schedule has been held yet." />
                </ContentCard>
                {sectionRows.length > 0 && (
                    <ContentCard title="Attendance by Section" subtitle="Share of each section's expected attendance, over all schedules">
                        <BarList rows={sectionRows} labelWidth={110} />
                    </ContentCard>
                )}
            </Box>

            <DataTable
                sx={{ mt: 3 }}
                title="Schedules"
                rows={schedules}
                empty="This activity has no schedules yet."
                columns={[
                    { key: 'title', label: 'Schedule', render: (item) => <StackedCell primary={item.title} secondary={item.schedule_no} /> },
                    { key: 'dates', label: 'Date', sortValue: (item) => item.first_date, render: (item) => item.dates ?? '—' },
                    { key: 'expected', label: 'Expected', render: (item) => (item.held ? item.expected : '—') },
                    { key: 'attended', label: 'Attended', render: (item) => (item.held ? item.attended : '—') },
                    { key: 'absent', label: 'Absent', render: (item) => item.absent ?? '—' },
                    { key: 'rate', label: 'Rate', cellSx: { fontWeight: 600 }, sortValue: (item) => item.attendance_rate, render: (item) => pct(item.attendance_rate) },
                    { key: 'status', label: 'Status', render: (item) => <StatusChip status={item.status} /> },
                    {
                        key: 'actions',
                        label: 'Actions',
                        render: (item) => <RowActions actions={[{ label: 'View Analytics', icon: 'chart', href: route('activities.analytics', item.id) }]} />,
                    },
                ]}
            />
        </>
    );
}
