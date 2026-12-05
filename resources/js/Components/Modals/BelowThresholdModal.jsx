import RollingAverage from '@/Components/Others/RollingAverage';
import DialogShell, { ModalBody, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import { belowThreshold } from '@/utils/rollingAverage';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import List from '@mui/material/List';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemText from '@mui/material/ListItemText';
import Typography from '@mui/material/Typography';

/**
 * Participants flagged by the rolling average analysis (from a dashboard's stat card), lowest rolling average first.
 * studentHref(analysis): the page of one student's analytics.
 */
export default function BelowThresholdModal({ open, onClose, analyses = [], studentHref, title = 'Below the Attendance Threshold' }) {
    const below = belowThreshold(analyses).sort((a, b) => (a.rolling_attendance ?? 0) - (b.rolling_attendance ?? 0));

    return (
        <DialogShell show={open} onClose={onClose} maxWidth="sm" dismissible labelledBy="belowThresholdTitle">
            <ModalHeader id="belowThresholdTitle" title={title} onClose={onClose} />
            <ModalBody>
                <Typography variant="body2" sx={{ color: 'text.secondary', mb: 2 }}>
                    Their moving average attendance (last activities) is below the threshold. Open one to see their attendance.
                </Typography>

                {below.length === 0 ? (
                    <Box sx={{ py: 4, textAlign: 'center', color: 'text.secondary' }}>No one is below the threshold right now.</Box>
                ) : (
                    <List disablePadding sx={{ border: 1, borderColor: 'divider', borderRadius: '5px', overflow: 'hidden' }}>
                        {below.map((analysis, index) => (
                            <ListItemButton key={analysis.user_id} component={Link} href={studentHref(analysis)} divider={index < below.length - 1} sx={{ gap: 2 }}>
                                <ListItemText
                                    primary={analysis.participant_name}
                                    secondary={
                                        <>
                                            {analysis.program ? `${analysis.program} · ` : ''}
                                            {analysis.trend === 'declining' ? 'declining · ' : ''}
                                            {analysis.activities_analyzed} activities
                                        </>
                                    }
                                    slotProps={{ primary: { sx: { fontWeight: 600 } } }}
                                />
                                <Box sx={{ textAlign: 'right', flexShrink: 0 }}>
                                    <Typography sx={{ fontWeight: 700 }}>
                                        <RollingAverage value={analysis.rolling_attendance} threshold={analysis.threshold} />
                                    </Typography>
                                    <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                        rolling avg
                                    </Typography>
                                </Box>
                                <Box sx={{ color: 'text.secondary', display: 'flex' }}>
                                    <Icon name="chevronRight" className="h-4 w-4" />
                                </Box>
                            </ListItemButton>
                        ))}
                    </List>
                )}
            </ModalBody>
        </DialogShell>
    );
}
