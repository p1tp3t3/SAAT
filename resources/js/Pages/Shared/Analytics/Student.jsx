import BackButton from '@/Components/Buttons/BackButton';
import PageMeta from '@/Components/Others/PageMeta';
import RollingAverageAnalysis from '@/Components/Cards/RollingAverageAnalysis';
import StatCard from '@/Components/Cards/StatCard';
import StudentHistoryTable from '@/Components/Lists/StudentHistoryTable';
import PageHeader from '@/Components/Others/PageHeader';
import { pct } from '@/utils/format';
import Box from '@mui/material/Box';

export default function Student({ student, stats, history, analysis, analysisWindow }) {
    const metrics = [
        ['Eligible Activities', stats.eligible, 'calendar', 'Ended activities open to the student (all of their schedules and days as one)'],
        ['Attended', stats.attended, 'checkCircle', 'Activities they checked in to on at least one day (on time or late)'],
        ['Missed', stats.missed, 'x', 'Eligible activities they did not check in to on any day'],
        ['Attendance Rate', pct(stats.attendance_rate), 'chart', "The average share of each activity's days they attended"],
    ];

    return (
        <>
            <PageMeta title={`${student.name} - Analytics`} />
            <PageHeader
                title={`${student.name} - Analytics`}
                subtitle={student.program?.abbreviation ?? 'Program not assigned'}
                // opened from the program head's Students, or the activity organizer's Students
                action={<BackButton href={route().current('program-head.*') ? route('program-head.students') : route('organizer.students.index')} />}
            />

            <Box sx={{ mb: 4, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, 1fr)', md: 'repeat(4, 1fr)' } }}>
                {metrics.map(([label, value, icon, description]) => (
                    <StatCard key={label} label={label} value={value} icon={icon} description={description} />
                ))}
            </Box>

            <RollingAverageAnalysis analysis={analysis} window={analysisWindow} sx={{ mb: 4 }} />

            <StudentHistoryTable list={history} />
        </>
    );
}
