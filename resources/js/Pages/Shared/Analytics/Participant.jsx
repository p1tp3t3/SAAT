import BackButton from '@/Components/Buttons/BackButton';
import PageMeta from '@/Components/Others/PageMeta';
import PredictionPipeline from '@/Components/Cards/PredictionPipeline';
import MetricTile from '@/Components/Cards/MetricTile';
import ParticipantHistoryTable from '@/Components/Lists/ParticipantHistoryTable';
import ContentCard from '@/Components/Others/ContentCard';
import PageHeader from '@/Components/Others/PageHeader';
import { pct } from '@/utils/format';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';

export default function Participant({ participant, stats, history, prediction, predictionWindow }) {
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
                // opened from the program head's Students, or the activity manager's Participants
                action={<BackButton href={route().current('program-head.*') ? route('program-head.students') : route('admin.participants.index')} />}
            />

            <Box sx={{ mb: 4, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, 1fr)', md: 'repeat(5, 1fr)' } }}>
                {metrics.map(([label, value]) => (
                    <MetricTile key={label} label={label} value={value} />
                ))}
            </Box>

            <Box sx={{ mb: 4, display: 'grid', gap: 3, gridTemplateColumns: { xs: '1fr', lg: '3fr 2fr' }, alignItems: 'start' }}>
                <PredictionPipeline prediction={prediction} window={predictionWindow} />
                <ContentCard title="Decision Support">
                    {prediction.flag_reason && (
                        <Alert severity={prediction.below_threshold ? 'error' : 'warning'} sx={{ mb: 2 }}>
                            {prediction.flag_reason}
                        </Alert>
                    )}
                    <Typography variant="body2">{prediction.reason}</Typography>
                    <Typography variant="body2" sx={{ fontWeight: 600, mt: 1.5 }}>
                        {prediction.consecutive_absences > 0
                            ? `${prediction.consecutive_absences} absence${prediction.consecutive_absences === 1 ? '' : 's'} in a row: this needs attention.`
                            : 'No consecutive absence pattern detected.'}
                    </Typography>
                    <Typography sx={{ color: 'text.secondary', mt: 1.5 }} variant="body2">
                        This estimate comes from the participant&apos;s recent attendance only and is not a guaranteed outcome.
                    </Typography>
                </ContentCard>
            </Box>

            <ParticipantHistoryTable list={history} />
        </>
    );
}
