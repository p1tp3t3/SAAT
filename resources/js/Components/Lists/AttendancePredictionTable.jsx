import DataTable, { StackedCell } from '@/Components/Lists/DataTable';
import StatusChip from '@/Components/Others/StatusChip';
import { pct, ucfirst } from '@/utils/format';
import Box from '@mui/material/Box';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';

const trendIcon = (trend) => (trend === 'improving' ? '↑' : trend === 'declining' ? '↓' : '→');

/**
 * Attendance predictions per participant (reports summary). title / action go in the table's toolbar; note is shown under it.
 */
export default function AttendancePredictionTable({ list, title, action, note, sx }) {
    return (
        <Box sx={sx}>
            <DataTable
                title={title}
                action={action}
                columns={[
                    {
                        key: 'participant',
                        label: 'Participant',
                        render: (prediction) => (
                            <Tooltip title={prediction.reason ?? ''} placement="top-start">
                                <span>
                                    <StackedCell
                                        primary={prediction.participant_name}
                                        secondary={`${prediction.program ?? 'Program not assigned'} · ${prediction.activities_analyzed} activities · ${prediction.consecutive_absences} consecutive absences`}
                                    />
                                </span>
                            </Tooltip>
                        ),
                    },
                    { key: 'rolling', label: 'Rolling Avg', render: (prediction) => pct(prediction.rolling_attendance) },
                    { key: 'trend', label: 'Trend', render: (prediction) => (prediction.trend ? `${trendIcon(prediction.trend)} ${ucfirst(prediction.trend)}` : 'N/A') },
                    {
                        key: 'predicted',
                        label: 'Predicted',
                        render: (prediction) => pct(prediction.predicted_attendance),
                    },
                    {
                        key: 'risk',
                        label: 'Risk',
                        render: (prediction) => (prediction.risk ? <StatusChip status={prediction.risk} label={prediction.risk.toUpperCase()} /> : 'N/A'),
                    },
                    {
                        key: 'alert',
                        label: 'Alert',
                        render: (prediction) =>
                            prediction.below_threshold ? (
                                <Tooltip title={prediction.flag_reason ?? ''}>
                                    <span>
                                        <StatusChip label={`Below ${Math.round(prediction.threshold)}%`} tone="error" />
                                    </span>
                                </Tooltip>
                            ) : prediction.trend === 'declining' ? (
                                <StatusChip label="Declining" tone="warning" />
                            ) : (
                                '—'
                            ),
                    },
                ]}
                rows={list}
                getRowKey={(prediction) => prediction.user_id}
                searchPlaceholder="Search participants..."
                empty="Not enough attendance data for predictions yet."
            />
            {note && (
                <Typography variant="caption" component="p" sx={{ color: 'text.secondary', mt: 1 }}>
                    {note}
                </Typography>
            )}
        </Box>
    );
}
