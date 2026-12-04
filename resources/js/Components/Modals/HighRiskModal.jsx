import DialogShell, { ModalBody, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import { isBelowThreshold, riskOf } from '@/utils/predictions';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import List from '@mui/material/List';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemText from '@mui/material/ListItemText';
import Typography from '@mui/material/Typography';

/**
 * Participants flagged by the prediction pipeline (from a dashboard's stat card), lowest predicted attendance first.
 * mode: 'below' (rolling or predicted attendance below the threshold, 75%) or 'high' (high risk).
 * studentHref(prediction): the page of one student's analytics.
 */
export default function HighRiskModal({ open, onClose, predictions = [], studentHref, title = 'High-Risk Participants', mode = 'high' }) {
    const pick = mode === 'below' ? isBelowThreshold : (prediction) => riskOf(prediction) === 'high';
    const high = predictions.filter(pick).sort((a, b) => (a.predicted_attendance ?? 0) - (b.predicted_attendance ?? 0));

    return (
        <DialogShell show={open} onClose={onClose} maxWidth="sm" dismissible labelledBy="highRiskTitle">
            <ModalHeader id="highRiskTitle" title={title} onClose={onClose} />
            <ModalBody>
                <Typography variant="body2" sx={{ color: 'text.secondary', mb: 2 }}>
                    {mode === 'below'
                        ? 'Their moving average attendance (last activities) is below the threshold. Open one to see their attendance.'
                        : "Predicted from each one's recent attendance (rolling average). Open one to see their attendance."}
                </Typography>

                {high.length === 0 ? (
                    <Box sx={{ py: 4, textAlign: 'center', color: 'text.secondary' }}>
                        {mode === 'below' ? 'No one is below the threshold right now.' : 'No one is at high risk right now.'}
                    </Box>
                ) : (
                    <List disablePadding sx={{ border: 1, borderColor: 'divider', borderRadius: '5px', overflow: 'hidden' }}>
                        {high.map((prediction, index) => (
                            <ListItemButton key={prediction.user_id} component={Link} href={studentHref(prediction)} divider={index < high.length - 1} sx={{ gap: 2 }}>
                                <ListItemText
                                    primary={prediction.participant_name}
                                    secondary={[
                                        prediction.program,
                                        `rolling ${prediction.rolling_attendance ?? '—'}%`,
                                        prediction.trend === 'declining' ? 'declining' : null,
                                        `${prediction.activities_analyzed} activities`,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                    slotProps={{ primary: { sx: { fontWeight: 600 } } }}
                                />
                                <Box sx={{ textAlign: 'right', flexShrink: 0 }}>
                                    <Typography sx={{ fontWeight: 700, color: 'error.main' }}>{prediction.predicted_attendance ?? '—'}%</Typography>
                                    <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                        predicted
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
