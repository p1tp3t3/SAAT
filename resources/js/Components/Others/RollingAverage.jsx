import { pct } from '@/utils/format';
import Box from '@mui/material/Box';

/**
 * A rolling (moving) average attendance, in red when it is below the attendance threshold (75% by default: the
 * analysis's own `threshold`), as the alert uses.
 */
export default function RollingAverage({ value, threshold = 75 }) {
    const below = value !== null && value !== undefined && Number(value) < Number(threshold ?? 75);

    return (
        <Box
            component="span"
            sx={{ color: below ? 'error.main' : 'inherit', fontWeight: below ? 700 : 'inherit' }}
            title={below ? `Below ${Math.round(threshold ?? 75)}%` : undefined}
        >
            {pct(value)}
        </Box>
    );
}
