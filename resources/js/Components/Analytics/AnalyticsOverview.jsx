import GroupRollingTable from '@/Components/Lists/GroupRollingTable';
import LowestAttendanceTable from '@/Components/Lists/LowestAttendanceTable';
import TrendLine from '@/Components/Charts/TrendLine';
import SectionCard from '@/Components/Cards/SectionCard';
import StatCard from '@/Components/Cards/StatCard';
import { pct } from '@/utils/format';
import { alertThreshold, averageRolling, belowThreshold } from '@/utils/rollingAverage';
import BelowThresholdModal from '@/Components/Modals/BelowThresholdModal';
import Box from '@mui/material/Box';
import { useState } from 'react';

/** Brings a section of the page into view (from a stat card). */
const scrollTo = (id) => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });

/** Each group's rolling average with its overall attendance rate (byYearLevel / byProgram, matched by label). */
const withRate = (rolling, overall) => rolling.map((group) => ({ ...group, attendance_rate: overall.find((row) => row.label === group.label)?.attendance_rate ?? null }));

/**
 * The body of an analytics page (Program Head and Activity Organizer, ProgramAttendanceService::analytics):
 * the totals, attendance per activity over time, by year level and by program, the rolling average analysis
 * and the students with the lowest attendance. studentHref(student) links to a student's analytics. showPrograms: false on
 * the page of one program (its By Program table would be a single row).
 */
export default function AnalyticsOverview({
    summary,
    trend,
    byYearLevel,
    byProgram,
    yearLevelRolling,
    programRolling,
    needsAttention,
    analyses,
    studentHref,
    showPrograms = true,
}) {
    const [showBelow, setShowBelow] = useState(false);

    return (
        <>
            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                <StatCard
                    label="Attendance Rate"
                    value={pct(summary.attendance_rate)}
                    icon="chart"
                    description="Expected attendances (completed activities) that happened"
                    onClick={() => scrollTo('analytics-trend')}
                />
                <StatCard
                    label="Absence Rate"
                    value={pct(summary.absence_rate)}
                    icon="x"
                    description="Share of expected attendances that were missed"
                    onClick={() => scrollTo('analytics-lowest')}
                />
                <StatCard
                    label="Avg. Rolling Average"
                    value={pct(averageRolling(analyses))}
                    icon="bolt"
                    description="Average moving average attendance of the students (their last activities)"
                    onClick={() => setShowBelow(true)}
                />
                <StatCard
                    onClick={() => setShowBelow(true)}
                    label={`Below ${alertThreshold(analyses)}%`}
                    value={belowThreshold(analyses).length}
                    icon="warning"
                    description={`Students whose moving average attendance is below ${alertThreshold(analyses)}% (rolling-average pipeline)`}
                />
            </Box>

            <Box id="analytics-trend" sx={{ scrollMarginTop: 16 }} />
            <SectionCard title="Attendance per Activity" subtitle="Completed activities, oldest first · hover a point for details" sx={{ mt: 4 }}>
                <TrendLine
                    points={trend.map((item) => ({
                        key: item.id,
                        label: item.date,
                        value: item.attendance_rate,
                        title: item.title,
                        detail: `${item.attended} of ${item.expected} students attended`,
                    }))}
                />
            </SectionCard>

            <Box id="analytics-groups" sx={{ mt: 3, scrollMarginTop: 16, display: 'grid', gap: 3 }}>
                <GroupRollingTable title="By Year Level" groupLabel="Year Level" list={withRate(yearLevelRolling, byYearLevel)} />
                {showPrograms && <GroupRollingTable title="By Program" groupLabel="Program" list={withRate(programRolling, byProgram)} />}
            </Box>

            <Box id="analytics-lowest" sx={{ scrollMarginTop: 16 }} />
            <LowestAttendanceTable list={needsAttention} studentHref={studentHref} sx={{ mt: 3 }} />

            <BelowThresholdModal
                title={`Students Below ${alertThreshold(analyses)}% Attendance`}
                open={showBelow}
                onClose={() => setShowBelow(false)}
                analyses={analyses}
                studentHref={(analysis) => studentHref({ id: analysis.user_id })}
            />
        </>
    );
}
