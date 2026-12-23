import { ucfirst } from '@/utils/format';
import Chip from '@mui/material/Chip';
import { alpha } from '@mui/material/styles';

/** Colour of each status word used in SAAT. */
const tones = {
    // activities
    active: 'success',
    pending: 'warning',
    completed: 'primary',
    cancelled: 'error',
    // attendance
    present: 'success',
    late: 'warning',
    partial: 'warning',
    attended: 'primary',
    absent: 'error',
    // import rows
    ready: 'success',
    duplicate: 'warning',
    invalid: 'error',
};

/**
 * Soft coloured pill for a status. `tone` overrides the colour (primary, success, warning, error, info, secondary).
 */
/** Words shown in place of a status: an activity not started yet is "Incoming" (not "Pending", which reads like waiting for approval). */
const labels = { pending: 'Incoming' };

export default function StatusChip({ status, label, tone, size = 'small', sx }) {
    const PALETTE = ['primary', 'secondary', 'success', 'warning', 'error', 'info'];
    const wanted = tone ?? tones[String(status).toLowerCase()];
    // an unknown tone falls back to primary instead of breaking the page
    const color = PALETTE.includes(wanted) ? wanted : 'primary';

    return (
        <Chip
            size={size}
            label={label ?? labels[String(status).toLowerCase()] ?? ucfirst(status)}
            sx={[
                (theme) => ({
                    bgcolor: alpha(theme.palette[color].main, theme.palette.mode === 'dark' ? 0.25 : 0.12),
                    color: theme.palette.mode === 'dark' ? theme.palette[color].light : theme.palette[color].dark,
                    fontSize: '0.75rem',
                }),
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
        />
    );
}
