import ContentCard from '@/Components/Others/ContentCard';
import RollingAverage from '@/Components/Others/RollingAverage';
import StatusChip from '@/Components/Others/StatusChip';
import { pct, ucfirst } from '@/utils/format';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';

/**
 * The rolling average analysis of one participant (App\Services\RollingAverage\Stages), step by step with their values.
 * analysis: AttendanceAnalysisService::present; window: [{ title, date, status, score }] oldest first.
 */
export default function RollingAverageAnalysis({ analysis, window }) {
    const stages = [
        {
            title: 'Attendance history',
            detail: 'Every ended activity open to the student: present = 100, missed = 0',
            value: null,
        },
        {
            title: `Rolling window (last ${analysis.rolling_window})`,
            detail: window.length ? null : 'No ended activities yet',
            value: window.length ? (
                <Stack direction="row" spacing={0.75} useFlexGap sx={{ flexWrap: 'wrap', justifyContent: 'flex-end' }}>
                    {window.map((record, index) => (
                        <Tooltip key={index} title={`${record.title} · ${record.date}`}>
                            <span>
                                <StatusChip status={record.status} label={`${ucfirst(record.status)} · ${Math.round(record.score * 100)}`} />
                            </span>
                        </Tooltip>
                    ))}
                </Stack>
            ) : null,
        },
        {
            title: 'Rolling (moving) average',
            // Moving Average = (x1 + x2 + ... + xn) / n, each activity as a percent
            detail: window.length ? `(${window.map((record) => Math.round(record.score * 100)).join(' + ')}) / ${window.length}` : 'Moving Average = (x₁ + x₂ + … + xₙ) / n',
            value: <RollingAverage value={analysis.rolling_attendance} threshold={analysis.threshold} />,
        },
        { title: 'Weighted rolling average', detail: 'Recent activities weigh more (1, 2, … n)', value: pct(analysis.weighted_rolling_average) },
        {
            title: 'Trend',
            detail: 'Newer half of the window against the older half',
            value: analysis.trend ? ucfirst(analysis.trend) : 'N/A',
        },
        {
            title: 'Attendance alert',
            detail: `Flagged when the moving average falls below ${Math.round(analysis.threshold ?? 75)}%`,
            value: analysis.below_threshold ? (
                <StatusChip label={`Below ${Math.round(analysis.threshold)}%`} tone="error" />
            ) : analysis.trend === 'declining' ? (
                <StatusChip label="Declining" tone="warning" />
            ) : (
                <StatusChip label="OK" tone="success" />
            ),
        },
    ];

    return (
        <ContentCard title="Rolling Average Analysis">
            <Box component="ol" sx={{ m: 0, p: 0, listStyle: 'none' }}>
                {stages.map((stage, index) => (
                    <Box
                        component="li"
                        key={stage.title}
                        sx={{
                            display: 'flex',
                            alignItems: 'center',
                            gap: 2,
                            py: 1.25,
                            borderTop: index ? 1 : 0,
                            borderColor: 'divider',
                        }}
                    >
                        <Box
                            sx={{
                                flexShrink: 0,
                                width: 24,
                                height: 24,
                                borderRadius: '50%',
                                display: 'grid',
                                placeItems: 'center',
                                fontSize: 12,
                                fontWeight: 700,
                                bgcolor: 'primary.main',
                                color: 'primary.contrastText',
                            }}
                        >
                            {index + 1}
                        </Box>
                        <Box sx={{ minWidth: 0, flex: 1 }}>
                            <Typography variant="body2" sx={{ fontWeight: 600 }}>
                                {stage.title}
                            </Typography>
                            {stage.detail && (
                                <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                    {stage.detail}
                                </Typography>
                            )}
                        </Box>
                        {stage.value !== null && <Box sx={{ flexShrink: 1, textAlign: 'right', fontWeight: 600, fontSize: 14, maxWidth: '60%' }}>{stage.value}</Box>}
                    </Box>
                ))}
            </Box>
        </ContentCard>
    );
}
