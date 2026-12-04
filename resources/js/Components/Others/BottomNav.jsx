import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import ButtonBase from '@mui/material/ButtonBase';
import Paper from '@mui/material/Paper';

const gradient = '#2563eb';

function Tab({ highlighted, icon, label, ...props }) {
    return (
        <ButtonBase
            {...props}
            sx={{
                display: 'flex',
                flexDirection: 'column',
                gap: 0.75,
                py: highlighted ? { xs: 1.5, md: 2 } : { xs: 1, md: 1.5 },
                borderRadius: highlighted ? { xs: '22px', md: '26px' } : { xs: 3, md: 4 },
                fontSize: '9px',
                fontWeight: 600,
                letterSpacing: '0.18em',
                textTransform: 'uppercase',
                ...(highlighted
                    ? { color: 'common.white', background: gradient, boxShadow: '0 12px 20px rgba(37,99,235,0.3)' }
                    : { color: 'text.secondary', bgcolor: 'action.hover' }),
            }}
        >
            <Icon name={icon} className="h-6 w-6" />
            {label}
        </ButtonBase>
    );
}

/**
 * Participant tab bar on phones (Home, Scan, History). The active tab gets the blue pill.
 * onScan: when given, Scan is a button (opens the camera on the home page) and is always highlighted.
 * hideFrom: breakpoint from which the bar is hidden ('md' or 'lg').
 */
export default function BottomNav({ active, onScan, hideFrom = 'lg' }) {
    const highlighted = onScan ? 'scanner' : active;

    return (
        <Paper
            square
            elevation={8}
            sx={{
                position: 'fixed',
                insetInline: 0,
                bottom: 0,
                zIndex: 20,
                px: { xs: 1.5, md: 2 },
                pt: 1.5,
                pb: 2.5,
                borderTop: 1,
                borderColor: 'divider',
                display: { xs: 'block', [hideFrom]: 'none' },
            }}
        >
            <Box sx={{ mx: 'auto', maxWidth: { md: 448 }, display: 'grid', gridTemplateColumns: 'repeat(3, 1fr)', alignItems: 'center', gap: { xs: 1, md: 1.5 } }}>
                <Tab component={Link} href={route('dashboard')} highlighted={highlighted === 'home'} icon="home" label="Dashboard" />
                {onScan ? (
                    <Tab onClick={onScan} highlighted icon="qr" label="Scan" />
                ) : (
                    <Tab component={Link} href={route('participant.scanner')} highlighted={highlighted === 'scanner'} icon="qr" label="Scan" />
                )}
                <Tab component={Link} href={route('participant.history')} highlighted={highlighted === 'history'} icon="clock" label="History" />
            </Box>
        </Paper>
    );
}
