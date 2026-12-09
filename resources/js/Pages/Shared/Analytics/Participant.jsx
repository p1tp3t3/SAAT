import BackButton from '@/Components/Buttons/BackButton';
import PageMeta from '@/Components/Others/PageMeta';
import RollingAverageAnalysis from '@/Components/Cards/RollingAverageAnalysis';
import MetricTile from '@/Components/Cards/MetricTile';
import ParticipantHistoryTable from '@/Components/Lists/ParticipantHistoryTable';
import PageHeader from '@/Components/Others/PageHeader';
import { pct } from '@/utils/format';
import Box from '@mui/material/Box';

export default function Participant({ participant, stats, history, analysis, analysisWindow }) {
    const metrics = [
        ['Eligible Activities', stats.eligible],
        ['Attended', stats.attended],
        ['Missed', stats.missed],
        ['Attendance Rate', pct(stats.attendance_rate)],
    ];

    return (
        <>
            <PageMeta title={`${participant.name} - Analytics`} />
            <PageHeader
                title={`${participant.name} - Analytics`}
                subtitle={participant.program?.abbreviation ?? 'Program not assigned'}
                // opened from the program head's Students, or the activity organizer's Participants
                action={<BackButton href={route().current('program-head.*') ? route('program-head.students') : route('admin.participants.index')} />}
            />

            <Box sx={{ mb: 4, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, 1fr)', md: 'repeat(4, 1fr)' } }}>
                {metrics.map(([label, value]) => (
                    <MetricTile key={label} label={label} value={value} />
                ))}
            </Box>

            <RollingAverageAnalysis analysis={analysis} window={analysisWindow} sx={{ mb: 4 }} />

            <ParticipantHistoryTable list={history} />
        </>
    );
}
