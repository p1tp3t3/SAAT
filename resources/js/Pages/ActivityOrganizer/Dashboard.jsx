import PageMeta from '@/Components/Others/PageMeta';
import StatCard from '@/Components/Cards/StatCard';
import ActivityPerformanceTable from '@/Components/Lists/ActivityPerformanceTable';
import ValueList from '@/Components/Lists/ValueList';
import SectionCard from '@/Components/Cards/SectionCard';
import TrendLine from '@/Components/Charts/TrendLine';
import BelowThresholdModal from '@/Components/Modals/BelowThresholdModal';
import { alertThreshold, belowThreshold } from '@/utils/rollingAverage';
import { pct } from '@/utils/format';
import Box from '@mui/material/Box';
import { useState } from 'react';

const grid = (columns) => ({ display: 'grid', gap: 3, gridTemplateColumns: columns });

/**
 * The activity organizer's dashboard: their own activities, attendance and analyses.
 */
export default function Dashboard({ stats, analyticsSummary, analyses, attendanceTrend, programsNeedingAttention, activityPerformance }) {
    const [showBelow, setShowBelow] = useState(false);

    return (
        <>
            <PageMeta title="Dashboard" heading="Dashboard" subtitle="Welcome back to your activity organizer panel" />
            {/* The figures: 4 per row on wide screens, 2 per row on phones. */}
            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(3, minmax(0, 1fr))' } }}>
                <StatCard
                    label="Total Activities"
                    href={route('admin.activities.index')}
                    description={`Activities you created, past and upcoming (${stats.schedules} schedules)`}
                    value={stats.total_activities}
                    icon="calendar"
                />
                <StatCard label="Participants" href={route('admin.participants.index')} description="Accounts with the Participant role" value={stats.participants} icon="group" />
                <StatCard
                    label="Attendance Rate"
                    href={route('admin.analytics')}
                    description="Share of expected participants who attended"
                    value={pct(stats.attendance_rate)}
                    icon="chart"
                />
                <StatCard
                    label="Total Attendance"
                    href={route('admin.reports.attendance')}
                    description="Time In records across all activities"
                    value={analyticsSummary.total_attendance ?? 'N/A'}
                    icon="checkCircle"
                />
                <StatCard
                    label="Absence Rate"
                    href={route('admin.analytics')}
                    description="Share of expected participants who did not attend"
                    value={pct(analyticsSummary.absence_rate)}
                    icon="x"
                />
                <StatCard
                    label={`Below ${alertThreshold(analyses)}% Attendance`}
                    onClick={() => setShowBelow(true)}
                    description={`Participants whose moving average attendance is below ${alertThreshold(analyses)}% (rolling-average pipeline)`}
                    value={belowThreshold(analyses).length}
                    icon="warning"
                />
            </Box>

            <Box sx={{ ...grid({ xs: '1fr', lg: '2fr 1fr' }), mt: 4 }}>
                <SectionCard
                    title="Attendance Trend"
                    subtitle="Share of expected participants who attended each of your latest activities, oldest first · hover a point for details"
                >
                    <TrendLine
                        points={attendanceTrend.map((item) => ({
                            key: item.id,
                            label: item.date,
                            value: item.attendance_rate,
                            title: item.title,
                            detail: `${item.present} of ${item.expected} participants attended`,
                        }))}
                    />
                </SectionCard>
                <ValueList
                    title="Programs Requiring Attention"
                    empty="No program attendance data available."
                    list={programsNeedingAttention.map((item) => ({
                        key: item.abbreviation,
                        label: item.abbreviation,
                        value: `${item.attendance_rate}%`,
                        valueColor: 'error.main',
                        href: route('admin.programs.show', item.id),
                    }))}
                />
            </Box>

            <ActivityPerformanceTable list={activityPerformance} />

            <BelowThresholdModal
                title={`Below ${alertThreshold(analyses)}% Attendance`}
                open={showBelow}
                onClose={() => setShowBelow(false)}
                analyses={analyses}
                studentHref={(analysis) => route('students.profile', { user: analysis.user_id, tab: 'analytics' })}
            />
        </>
    );
}
