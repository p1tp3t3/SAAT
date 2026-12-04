import Alert from '@mui/material/Alert';
import Slide from '@mui/material/Slide';
import Snackbar from '@mui/material/Snackbar';

/** Slides in from the right edge (and back out when it closes). */
function SlideFromRight(props) {
    return <Slide {...props} direction="left" />;
}

/**
 * Short pop-up message, in the bottom-right corner (or position 'top-right'), sliding in from the right.
 * message: text or null (hidden); open: shown or not (keeps the message while it slides out).
 */
export default function Notice({ message, open, severity = 'success', onClose, duration = 4000, position = 'bottom-right' }) {
    return (
        <Snackbar
            open={open ?? Boolean(message)}
            autoHideDuration={duration}
            onClose={onClose}
            anchorOrigin={{ vertical: position === 'top-right' ? 'top' : 'bottom', horizontal: 'right' }}
            slots={{ transition: SlideFromRight }}
            slotProps={{ transition: { timeout: { enter: 300, exit: 200 } } }}
        >
            <Alert severity={severity} variant="filled" onClose={onClose} sx={{ fontWeight: 600 }} role="status">
                {message}
            </Alert>
        </Snackbar>
    );
}
