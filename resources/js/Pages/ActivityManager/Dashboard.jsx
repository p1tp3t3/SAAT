import PageMeta from '@/Components/Others/PageMeta';
import StatCard from '@/Components/Cards/StatCard';
import ActivityPerformanceTable from '@/Components/Lists/ActivityPerformanceTable';
import ValueList from '@/Components/Lists/ValueList';
import HighRiskModal from '@/Components/Modals/HighRiskModal';
import { alertThreshold, belowThreshold } from '@/utils/predictions';
import { pct } from '@/utils/format';
import Box from '@mui/material/Box';
import { useState } from 'react';

const grid = (columns) => ({ display: 'grid', gap: 3, gridTemplateColumns: columns });

/**
 * The activity manager's dashboard: their own activities, attendance and predictions.
 */
export default function Dashboard({ stats, analyticsSummary, predictions, attendanceTrend, programsNeedingAttention, activityPerformance }) {
    const [showRisk, setShowRisk] = useState(false);

    return (
        <>
            <PageMeta title="Dashboard" heading="Dashboard" subtitle="Welcome back to your activity manager panel" />
            {/* All 10 figures in full rows: 5 + 5 on wide screens, 2 per row on phones. */}
            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                <StatCard
                    label="Total Activities"
                    href={route('admin.activities.index')}
                    description="All activities, past and upcoming"
                    value={stats.total_activities}
                    icon="calendar"
                />
                <StatCard label="Total Users" description="Every account: administrators, activity managers and participants" value={stats.total_users} icon="users" />
                <StatCard label="Participants" href={route('admin.participants.index')} description="Accounts with the Participant role" value={stats.participants} icon="group" />
                <StatCard
                    label="Attendance Rate"
                    href={route('admin.analytics')}
                    description="Share of expected participants who attended"
                    value={pct(stats.attendance_rate)}
                    icon="chart"
                />
                <StatCard label="Programs" description="Academic programs set up in the system" value={stats.total_programs} icon="document" />
                <StatCard label="Activity Managers" description="Accounts that create and manage activities" value={stats.total_managers} icon="users" />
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
                    label={`Below ${alertThreshold(predictions)}% Attendance`}
                    onClick={() => setShowRisk(true)}
                    description={`Participants whose moving average attendance is below ${alertThreshold(predictions)}% (rolling-average pipeline)`}
                    value={belowThreshold(predictions).length}
                    icon="warning"
                />
            </Box>

            <Box sx={{ ...grid({ xs: '1fr', lg: 'repeat(2, 1fr)' }), mt: 4 }}>
                <ValueList
                    title="Attendance Trend"
                    empty="No attendance data available."
                    list={attendanceTrend.map((period) => ({ key: period.date, label: period.date, value: `${period.attendance_rate}%` }))}
                />
                <ValueList
                    title="Programs Requiring Attention"
                    empty="No program attendance data available."
                    list={programsNeedingAttention.map((item) => ({
                        key: item.abbreviation,
                        label: item.abbreviation,
                        value: `${item.attendance_rate}%`,
                        valueColor: 'error.main',
                    }))}
                />
            </Box>

            <ActivityPerformanceTable list={activityPerformance} />

            <HighRiskModal
                mode="below"
                title={`Below ${alertThreshold(predictions)}% Attendance`}
                open={showRisk}
                onClose={() => setShowRisk(false)}
                predictions={predictions}
                studentHref={(prediction) => route('admin.participants.analytics', prediction.user_id)}
            />
        </>
    );
}
