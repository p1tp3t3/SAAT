import DataTable, { StackedCell, idNumberColumn } from '@/Components/Lists/DataTable';
import RollingAverage from '@/Components/Others/RollingAverage';
import StatusChip from '@/Components/Others/StatusChip';
import { ucfirst } from '@/utils/format';
import Box from '@mui/material/Box';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';

const trendIcon = (trend) => (trend === 'improving' ? '↑' : trend === 'declining' ? '↓' : '→');

/**
 * The rolling average analysis per participant (reports summary). title / action go in the table's toolbar; note is shown under it.
 */
export default function RollingAverageTable({ list, title, action, note, sx }) {
    return (
        <Box sx={sx}>
            <DataTable
                title={title}
                action={action}
                columns={[
                    idNumberColumn(),
                    {
                        key: 'participant',
                        label: 'Participant',
                        render: (analysis) => (
                            <Tooltip title={analysis.reason ?? ''} placement="top-start">
                                <span>
                                    <StackedCell
                                        primary={analysis.participant_name}
                                        secondary={`${analysis.program ?? 'Program not assigned'} · ${analysis.activities_analyzed} activities · ${analysis.consecutive_absences} consecutive absences`}
                                    />
                                </span>
                            </Tooltip>
                        ),
                    },
                    { key: 'rolling', label: 'Rolling Avg', render: (analysis) => <RollingAverage value={analysis.rolling_attendance} threshold={analysis.threshold} /> },
                    { key: 'trend', label: 'Trend', render: (analysis) => (analysis.trend ? `${trendIcon(analysis.trend)} ${ucfirst(analysis.trend)}` : 'N/A') },
                    {
                        key: 'alert',
                        label: 'Alert',
                        render: (analysis) =>
                            analysis.below_threshold ? (
                                <Tooltip title={analysis.flag_reason ?? ''}>
                                    <span>
                                        <StatusChip label={`Below ${Math.round(analysis.threshold)}%`} tone="error" />
                                    </span>
                                </Tooltip>
                            ) : analysis.trend === 'declining' ? (
                                <StatusChip label="Declining" tone="warning" />
                            ) : (
                                '—'
                            ),
                    },
                ]}
                rows={list}
                getRowKey={(analysis) => analysis.user_id}
                searchPlaceholder="Search participants..."
                empty="Not enough attendance data for the rolling average yet."
            />
            {note && (
                <Typography variant="caption" component="p" sx={{ color: 'text.secondary', mt: 1 }}>
                    {note}
                </Typography>
            )}
        </Box>
    );
}
