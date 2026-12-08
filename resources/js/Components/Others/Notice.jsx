import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Fade from '@mui/material/Fade';
import IconButton from '@mui/material/IconButton';
import Paper from '@mui/material/Paper';
import Snackbar from '@mui/material/Snackbar';
import Typography from '@mui/material/Typography';

const ICONS = { success: 'checkCircle', info: 'info', warning: 'warning', error: 'xCircle' };

/**
 * Short pop-up message at the top right (over the top bar); position 'bottom-right' puts it in the bottom-right
 * corner. A small plain card: an icon in its severity's colour, the message and a close button. It fades in, and hides
 * by itself (hovering keeps it open).
 * message: text or null (hidden); open: shown or not (keeps the message while it closes).
 */
export default function Notice({ message, open, severity = 'success', onClose, duration = 4000, position = 'top-right' }) {
    const top = position !== 'bottom-right';
    const tone = ICONS[severity] ? severity : 'success';

    return (
        <Snackbar
            open={open ?? Boolean(message)}
            autoHideDuration={duration}
            onClose={(event, reason) => reason !== 'clickaway' && onClose?.(event, reason)}
            anchorOrigin={{ vertical: top ? 'top' : 'bottom', horizontal: 'right' }}
            slots={{ transition: Fade }}
            // at the very top of the screen, over the top bar
            sx={top ? { top: { xs: 12, sm: 12 }, right: { xs: 12, sm: 16 } } : undefined}
        >
            <Paper
                role={tone === 'error' ? 'alert' : 'status'}
                elevation={0}
                sx={{
                    display: 'flex',
                    alignItems: 'flex-start',
                    gap: 1.25,
                    width: { xs: '100%', sm: 'auto' },
                    maxWidth: { sm: 380 },
                    py: 1,
                    pl: 1.5,
                    pr: 0.75,
                    borderRadius: '5px',
                    border: 1,
                    borderColor: 'divider',
                    boxShadow: '0 4px 12px rgba(0, 0, 0, 0.08)',
                }}
            >
                <Box aria-hidden sx={{ display: 'flex', flexShrink: 0, mt: '5px', color: `${tone}.main` }}>
                    <Icon name={ICONS[tone]} className="h-4 w-4" />
                </Box>
                <Typography variant="body2" sx={{ flex: 1, minWidth: 0, py: '3px', overflowWrap: 'anywhere' }}>
                    {message}
                </Typography>
                <IconButton size="small" onClick={onClose} aria-label="Close" sx={{ color: 'text.secondary', p: 0.75 }}>
                    <Icon name="x" className="h-3.5 w-3.5" />
                </IconButton>
            </Paper>
        </Snackbar>
    );
}
