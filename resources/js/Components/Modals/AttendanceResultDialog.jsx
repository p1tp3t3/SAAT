import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import Avatar from '@mui/material/Avatar';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Dialog from '@mui/material/Dialog';
import DialogContent from '@mui/material/DialogContent';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';

const meters = (value, prefix = '') => (value !== undefined && Number.isFinite(Number(value)) ? `${prefix}${Math.round(Number(value))} meters` : '—');

/**
 * "TIME IN / TIME OUT SUCCESSFUL" after a participant marks attendance: its times, distance and accuracy (not their profile).
 * result: the scan response, or null.
 */
export default function AttendanceResultDialog({ result, doneHref }) {
    const isOut = result?.mode === 'time-out';

    return (
        <Dialog open={Boolean(result)} maxWidth="xs" fullWidth>
            <DialogContent sx={{ textAlign: 'center', p: 3 }}>
                <Avatar sx={(theme) => ({ mx: 'auto', mb: 1.5, width: 56, height: 56, bgcolor: alpha(theme.palette.success.main, 0.15), color: 'success.main' })}>
                    <Icon name="checkCircle" className="h-8 w-8" />
                </Avatar>
                <Typography sx={{ fontWeight: 700 }} variant="h6">
                    {isOut ? 'TIME OUT SUCCESSFUL' : 'TIME IN SUCCESSFUL'}
                </Typography>
                {result?.activity && <Typography sx={{ color: 'text.secondary' }}>{result.activity}</Typography>}

                <Box sx={{ mt: 2.5, p: 2, borderRadius: '5px', bgcolor: 'action.hover', textAlign: 'left' }}>
                    <Stack spacing={0.75}>
                        <Typography sx={{ color: 'text.secondary' }} variant="body2">
                            <strong>Time In:</strong> {result?.time_in || result?.attendance_time || '—'}
                        </Typography>
                        {isOut && (
                            <>
                                <Typography sx={{ color: 'text.secondary' }} variant="body2">
                                    <strong>Time Out:</strong> {result?.time_out || result?.attendance_time}
                                </Typography>
                                <Typography sx={{ color: 'text.secondary' }} variant="body2">
                                    <strong>Duration:</strong> {result?.duration || '—'}
                                </Typography>
                            </>
                        )}
                        {result?.kiosk && (
                            <Typography sx={{ color: 'text.secondary' }} variant="body2">
                                <strong>Kiosk:</strong> {result.kiosk}
                            </Typography>
                        )}
                        <Typography sx={{ color: 'text.secondary' }} variant="body2">
                            <strong>Distance from Venue:</strong> {meters(result?.distance)}
                        </Typography>
                        <Typography sx={{ color: 'text.secondary' }} variant="body2">
                            <strong>GPS Accuracy:</strong> {meters(result?.accuracy, '±')}
                        </Typography>
                    </Stack>
                </Box>

                {!isOut && result?.kiosk && (
                    <Typography variant="body2" sx={{ mt: 2 }}>
                        Time Out at this same kiosk, <strong>{result.kiosk}</strong>.
                    </Typography>
                )}

                <Button component={Link} href={doneHref} fullWidth size="large" variant="contained" sx={{ mt: 2.5, borderRadius: 3, bgcolor: '#2563eb' }}>
                    Done
                </Button>
            </DialogContent>
        </Dialog>
    );
}
