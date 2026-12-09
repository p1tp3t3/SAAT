import ProgramActivityTable from '@/Components/Lists/ProgramActivityTable';
import StatCard from '@/Components/Cards/StatCard';
import ProgramPicker, { programLabel } from '@/Components/Inputs/ProgramPicker';
import ValueList from '@/Components/Lists/ValueList';
import BelowThresholdModal from '@/Components/Modals/BelowThresholdModal';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { alertThreshold, belowThreshold } from '@/utils/rollingAverage';
import { pct } from '@/utils/format';
import Box from '@mui/material/Box';
import { useState } from 'react';

/**
 * Program Head dashboard: attendance of the students in their programs, laid out like the admin dashboard.
 */
export default function Dashboard({ programs, selectedProgram, summary, trend, needsAttention, activities, analyses }) {
    const query = selectedProgram ? { program: selectedProgram } : {};
    const [showBelow, setShowBelow] = useState(false);

    return (
        <>
            <PageMeta title="Dashboard" />
            <PageHeader
                title="Dashboard"
                subtitle={`Attendance of ${programLabel(programs, selectedProgram)} students`}
                action={<ProgramPicker programs={programs} selected={selectedProgram} />}
            />

            <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                <StatCard
                    label="Students"
                    href={route('program-head.students', query)}
                    value={summary.students}
                    icon="group"
                    description="Participants enrolled in these programs"
                />
                <StatCard
                    label="Activities"
                    href={route('program-head.attendance', query)}
                    value={summary.activities}
                    icon="calendar"
                    description={`Activities open to these programs (${summary.schedules} schedules, cancelled ones left out)`}
                />
                <StatCard label="Completed" href={route('program-head.attendance', query)} value={summary.completed} icon="checkCircle" description="Schedules that have ended" />
                <StatCard
                    label="Upcoming"
                    href={route('program-head.attendance', query)}
                    value={summary.upcoming}
                    icon="clock"
                    description="Schedules still running or not started yet"
                />
                <StatCard
                    label="Attendance Rate"
                    href={route('program-head.analytics', query)}
                    value={pct(summary.attendance_rate)}
                    icon="chart"
                    description="Expected student attendances (completed activities) that happened"
                />
                <StatCard label="Attended" href={route('program-head.analytics', query)} value={summary.attended} icon="checkCircle" description="Times students checked in" />
                <StatCard label="Absences" href={route('program-head.analytics', query)} value={summary.absent} icon="x" description="Times students missed a completed activity" />
                <StatCard
                    label="Absence Rate"
                    href={route('program-head.analytics', query)}
                    value={pct(summary.absence_rate)}
                    icon="x"
                    description="Share of expected attendances that were missed"
                />
                <StatCard
                    label={`Below ${alertThreshold(analyses)}% Attendance`}
                    value={belowThreshold(analyses).length}
                    icon="warning"
                    description={`Students whose moving average attendance is below ${alertThreshold(analyses)}% (rolling-average pipeline)`}
                    onClick={() => setShowBelow(true)}
                />
            </Box>

            <Box sx={{ mt: 4, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: 'repeat(2, 1fr)' } }}>
                <ValueList
                    title="Attendance by Activity"
                    empty="No completed activities yet."
                    list={trend.map((item) => ({ key: item.key, label: item.label, value: pct(item.rate) }))}
                />
                <ValueList
                    title="Students Needing Attention"
                    empty="No attendance data yet."
                    list={needsAttention.map((student) => ({
                        key: student.id,
                        label: `${student.name}${student.program ? ` · ${student.program}` : ''} · ${student.missed} missed`,
                        value: pct(student.attendance_rate),
                        valueColor: 'error.main',
                    }))}
                />
            </Box>

            <ProgramActivityTable recent title="Recent Activities" list={activities} query={query} pageSize={5} sx={{ mt: 4 }} />

            <BelowThresholdModal
                title={`Students Below ${alertThreshold(analyses)}% Attendance`}
                open={showBelow}
                onClose={() => setShowBelow(false)}
                analyses={analyses}
                studentHref={(analysis) => route('students.profile', { user: analysis.user_id, tab: 'analytics' })}
            />
        </>
    );
}
