import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';

/**
 * Compact figure with a small uppercase label. `color` tints the tile (omit for a plain one).
 * size="large" for headline totals.
 */
export default function MetricTile({ label, value, color, size = 'medium', sx }) {
    const large = size === 'large';

    return (
        <Paper
            sx={[
                (theme) => ({
                    p: large ? 3 : 2,
                    borderRadius: '5px',
                    boxShadow: large ? 3 : 1,
                    height: '100%',
                    ...(color
                        ? {
                              bgcolor: alpha(theme.palette[color].main, theme.palette.mode === 'dark' ? 0.18 : 0.08),
                              border: 1,
                              borderColor: alpha(theme.palette[color].main, 0.2),
                          }
                        : {}),
                }),
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
        >
            <Typography
                variant="caption"
                sx={(theme) => ({
                    fontWeight: 600,
                    textTransform: 'uppercase',
                    letterSpacing: '0.05em',
                    color: color ? (theme.palette.mode === 'dark' ? theme.palette[color].light : theme.palette[color].dark) : 'text.secondary',
                })}
            >
                {label}
            </Typography>
            <Typography sx={{ fontWeight: 700, mt: 1, fontSize: large ? '1.375rem' : '1.125rem' }}>{value}</Typography>
        </Paper>
    );
}
