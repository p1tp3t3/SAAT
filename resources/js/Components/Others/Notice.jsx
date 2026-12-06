import Icon from '@/Components/Others/Icon';
import Box from '@mui/material/Box';
import Grow from '@mui/material/Grow';
import IconButton from '@mui/material/IconButton';
import Paper from '@mui/material/Paper';
import Snackbar from '@mui/material/Snackbar';
import Typography from '@mui/material/Typography';
import { alpha, keyframes } from '@mui/material/styles';
import { forwardRef } from 'react';

/** Per severity: the heading and the icon. */
const KINDS = {
    success: { title: 'Success', icon: 'checkCircle' },
    info: { title: 'Information', icon: 'info' },
    warning: { title: 'Warning', icon: 'warning' },
    error: { title: 'Something went wrong', icon: 'xCircle' },
};

/** The bar at the bottom empties while the message is shown (paused while hovered, as the timer is). */
const countdown = keyframes`
    from { transform: scaleX(1); }
    to { transform: scaleX(0); }
`;

/** The icon badge pulses once as the card pops in. */
const ping = keyframes`
    0% { transform: scale(0.4); opacity: 0; }
    60% { transform: scale(1.15); opacity: 1; }
    100% { transform: scale(1); }
`;

/** Pops in: grows from its corner with a slight overshoot, and shrinks away when it closes. */
const PopIn = forwardRef(function PopIn(props, ref) {
    return <Grow ref={ref} {...props} easing={{ enter: 'cubic-bezier(0.34, 1.56, 0.64, 1)', exit: 'cubic-bezier(0.4, 0, 1, 1)' }} />;
});

/**
 * Short pop-up message at the top right (over the top bar); position 'bottom-right' puts it in the bottom-right
 * corner. A card with a tinted icon for its severity, a heading and the message, a close button, and a bar that
 * counts down until it hides (hovering keeps it open). It pops in from its corner and shrinks away.
 * message: text or null (hidden); open: shown or not (keeps the message while it closes).
 */
export default function Notice({ message, open, severity = 'success', onClose, duration = 4000, position = 'top-right' }) {
    const top = position !== 'bottom-right';
    const kind = KINDS[severity] ?? KINDS.success;
    const shown = open ?? Boolean(message);

    return (
        <Snackbar
            open={shown}
            autoHideDuration={duration}
            onClose={(event, reason) => reason !== 'clickaway' && onClose?.(event, reason)}
            anchorOrigin={{ vertical: top ? 'top' : 'bottom', horizontal: 'right' }}
            slots={{ transition: PopIn }}
            slotProps={{ transition: { timeout: { enter: 380, exit: 180 }, style: { transformOrigin: top ? 'top right' : 'bottom right' } } }}
            // at the very top of the screen, over the top bar
            sx={top ? { top: { xs: 12, sm: 12 }, right: { xs: 12, sm: 16 } } : undefined}
        >
            <Paper
                role={severity === 'error' ? 'alert' : 'status'}
                elevation={0}
                sx={(theme) => {
                    const tone = theme.palette[severity] ?? theme.palette.success;
                    const dark = theme.palette.mode === 'dark';

                    return {
                        position: 'relative',
                        overflow: 'hidden',
                        width: { xs: '100%', sm: 380 },
                        display: 'flex',
                        alignItems: 'flex-start',
                        gap: 1.5,
                        p: 1.75,
                        pr: 1,
                        borderRadius: 3,
                        bgcolor: 'background.paper',
                        border: 1,
                        borderColor: dark ? 'rgba(255, 255, 255, 0.12)' : alpha(tone.main, 0.25),
                        boxShadow: dark ? '0 16px 40px rgba(0, 0, 0, 0.6)' : `0 16px 40px ${alpha(theme.palette.grey[900], 0.14)}, 0 2px 6px ${alpha(tone.main, 0.12)}`,
                        '&:hover .notice-countdown': { animationPlayState: 'paused' },
                    };
                }}
            >
                <Box
                    aria-hidden
                    sx={(theme) => {
                        const tone = theme.palette[severity] ?? theme.palette.success;

                        return {
                            width: 40,
                            height: 40,
                            flexShrink: 0,
                            borderRadius: '50%',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            color: theme.palette.mode === 'dark' ? tone.light : tone.main,
                            bgcolor: alpha(tone.main, theme.palette.mode === 'dark' ? 0.22 : 0.12),
                            animation: shown ? `${ping} 450ms cubic-bezier(0.34, 1.56, 0.64, 1) 120ms both` : 'none',
                            '@media (prefers-reduced-motion: reduce)': { animation: 'none' },
                        };
                    }}
                >
                    <Icon name={kind.icon} className="h-5 w-5" />
                </Box>

                <Box sx={{ flex: 1, minWidth: 0, pt: 0.25 }}>
                    <Typography sx={{ fontWeight: 700, fontSize: '0.9375rem', lineHeight: 1.3 }}>{kind.title}</Typography>
                    <Typography variant="body2" sx={{ color: 'text.secondary', mt: 0.25, overflowWrap: 'anywhere' }}>
                        {message}
                    </Typography>
                </Box>

                <IconButton size="small" onClick={onClose} aria-label="Close" sx={{ color: 'text.secondary', mt: -0.25 }}>
                    <Icon name="x" className="h-4 w-4" />
                </IconButton>

                {/* time left before it hides */}
                {duration && (
                    <Box
                        aria-hidden
                        className="notice-countdown"
                        sx={(theme) => ({
                            position: 'absolute',
                            left: 0,
                            right: 0,
                            bottom: 0,
                            height: 3,
                            transformOrigin: 'left',
                            bgcolor: (theme.palette[severity] ?? theme.palette.success).main,
                            opacity: 0.85,
                            animation: shown ? `${countdown} ${duration}ms linear forwards` : 'none',
                            '@media (prefers-reduced-motion: reduce)': { animation: 'none', opacity: 0 },
                        })}
                    />
                )}
            </Paper>
        </Snackbar>
    );
}
