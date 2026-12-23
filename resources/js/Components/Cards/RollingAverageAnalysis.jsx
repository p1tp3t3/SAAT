import ContentCard from '@/Components/Others/ContentCard';
import RollingAverage from '@/Components/Others/RollingAverage';
import { pct, ucfirst } from '@/utils/format';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';

/**
 * The rolling average analysis of one student (App\Services\RollingAverage\Stages): what it means (Decision Support),
 * its numbers, and the activities they come from.
 * analysis: AttendanceAnalysisService::present; window: [{ title, date, status, days, attended, score }] oldest first, one per
 * activity (all of its schedules together).
 */
export default function RollingAverageAnalysis({ analysis, window, sx }) {
    if (!window.length) {
        return (
            <ContentCard title="Rolling Average Analysis" sx={sx}>
                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                    No ended activities yet.
                </Typography>
            </ContentCard>
        );
    }

    const absences = analysis.consecutive_absences;
    const threshold = analysis.threshold ?? 75;
    // a low average of one or two activities is not flagged yet (alert_min_activities)
    const meets = analysis.rolling_attendance >= threshold;
    const severity = analysis.below_threshold ? 'error' : analysis.flag_reason ? 'warning' : meets ? 'success' : 'info';
    const decision =
        analysis.flag_reason ??
        (meets
            ? `Moving average attendance of ${pct(analysis.rolling_attendance)} meets the ${Math.round(threshold)}% threshold.`
            : 'Not enough ended activities yet to flag the student.');
    const figures = [
        ['Rolling average', <RollingAverage key="average" value={analysis.rolling_attendance} threshold={analysis.threshold} />],
        ['Trend', analysis.trend ? ucfirst(analysis.trend) : 'N/A'],
        ['Absences in a row', absences],
    ];

    return (
        <ContentCard title="Rolling Average Analysis" sx={sx}>
            <Alert severity={severity}>
                <strong>Decision Support:</strong> {decision}
            </Alert>

            <Box sx={{ my: 3, display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, 1fr)', md: 'repeat(3, 1fr)' } }}>
                {figures.map(([label, value]) => (
                    <Box key={label}>
                        <Typography variant="caption" component="div" sx={{ color: 'text.secondary' }}>
                            {label}
                        </Typography>
                        <Box sx={{ fontWeight: 700, fontSize: '1.125rem' }}>{value}</Box>
                    </Box>
                ))}
            </Box>

            <Typography variant="body2" sx={{ fontWeight: 600, pt: 2, borderTop: 1, borderColor: 'divider' }}>
                {window.length === 1 ? 'Last activity' : `Last ${window.length} activities`}
            </Typography>
            {/* side by side; on a phone, one per line */}
            <Box
                component="ul"
                sx={{
                    m: 0,
                    mt: 1.5,
                    p: 0,
                    listStyle: 'none',
                    display: 'grid',
                    gap: 2,
                    gridTemplateColumns: { xs: '1fr', md: `repeat(${Math.max(window.length, 4)}, minmax(0, 1fr))` },
                }}
            >
                {window.map((record, index) => (
                    <Box
                        component="li"
                        key={index}
                        sx={{
                            display: 'flex',
                            flexDirection: { xs: 'row', md: 'column' },
                            alignItems: { xs: 'center', md: 'flex-start' },
                            justifyContent: 'space-between',
                            gap: 1,
                        }}
                    >
                        <Box sx={{ minWidth: 0 }}>
                            <Typography variant="body2">{record.title}</Typography>
                            <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                {record.date}
                                {record.days > 1 && ` · ${record.attended} of ${record.days} days`}
                            </Typography>
                        </Box>
                        <Typography variant="body2" sx={{ fontWeight: 700, color: record.score === 0 ? 'error.main' : record.score < 1 ? 'warning.main' : 'success.main' }}>
                            {Math.round(record.score * 100)}%
                        </Typography>
                    </Box>
                ))}
            </Box>

            <Typography variant="caption" component="div" sx={{ color: 'text.secondary', mt: 3 }}>
                Rolling average = ({window.map((record) => Math.round(record.score * 100)).join(' + ')}) ÷ {window.length} = {pct(analysis.rolling_attendance)}. Each activity is
                the share of its days attended (all of its schedules together; late counts as attended): every day = 100, none = 0.
            </Typography>
        </ContentCard>
    );
}
