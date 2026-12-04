import LowestAttendanceTable from '@/Components/Lists/LowestAttendanceTable';
import BarList from '@/Components/Charts/BarList';
import RiskPie from '@/Components/Charts/RiskPie';
import TrendLine from '@/Components/Charts/TrendLine';
import SectionCard from '@/Components/Cards/SectionCard';
import StatCard from '@/Components/Cards/StatCard';
import { pct } from '@/utils/format';
import { alertThreshold, averagePrediction, belowThreshold, riskCounts } from '@/utils/predictions';
import HighRiskModal from '@/Components/Modals/HighRiskModal';
import Box from '@mui/material/Box';
import { useState } from 'react';

/** Brings a section of the page into view (from a stat card). */
const scrollTo = (id) => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });

const groupDetail = (row) => `${row.students} students · attended ${row.attended} of ${row.eligible}`;

/**
 * The body of an analytics page (Program Head and Activity Manager, ProgramAttendanceService::analytics):
 * the totals, attendance per activity over time, by year level and by program, predicted risk (rolling average)
 * and the students with the lowest attendance. studentHref(student) links to a student's analytics.
 */
export default function AnalyticsOverview({ summary, trend, byYearLevel, byProgram, needsAttention, predictions, studentHref }) {
    const risk = riskCounts(predictions);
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
                    label="Avg. Prediction"
                    value={pct(averagePrediction(predictions))}
                    icon="bolt"
                    description="Average predicted attendance of the students"
                    onClick={() => scrollTo('analytics-risk')}
                />
                <StatCard
                    onClick={() => setShowBelow(true)}
                    label={`Below ${alertThreshold(predictions)}%`}
                    value={belowThreshold(predictions).length}
                    icon="warning"
                    description={`Students whose moving average attendance is below ${alertThreshold(predictions)}% (rolling-average pipeline)`}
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

            <Box id="analytics-groups" sx={{ mt: 3, scrollMarginTop: 16, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: 'repeat(2, 1fr)' } }}>
                <SectionCard title="By Year Level" subtitle="Attendance rate of each year level">
                    <BarList rows={byYearLevel.map((row) => ({ key: row.label, label: row.label, value: row.attendance_rate, detail: groupDetail(row) }))} />
                </SectionCard>
                <SectionCard title="By Program" subtitle="Attendance rate of each program">
                    <BarList labelWidth={104} rows={byProgram.map((row) => ({ key: row.label, label: row.label, value: row.attendance_rate, detail: groupDetail(row) }))} />
                </SectionCard>
            </Box>

            <Box id="analytics-risk" sx={{ scrollMarginTop: 16 }} />
            <SectionCard title="Predicted Risk" subtitle="How likely the students are to attend upcoming activities" sx={{ mt: 3 }}>
                <RiskPie risk={risk} />
            </SectionCard>

            <Box id="analytics-lowest" sx={{ scrollMarginTop: 16 }} />
            <LowestAttendanceTable list={needsAttention} predictions={predictions} studentHref={studentHref} sx={{ mt: 3 }} />

            <HighRiskModal
                mode="below"
                title={`Students Below ${alertThreshold(predictions)}% Attendance`}
                open={showBelow}
                onClose={() => setShowBelow(false)}
                predictions={predictions}
                studentHref={(prediction) => studentHref({ id: prediction.user_id })}
            />
        </>
    );
}
