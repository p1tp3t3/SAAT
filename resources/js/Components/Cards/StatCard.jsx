import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import ButtonBase from '@mui/material/ButtonBase';
import Paper from '@mui/material/Paper';
import Skeleton from '@mui/material/Skeleton';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';

/**
 * Compact number tile: a thin main-blue left edge, a small label, the value, and an optional small icon badge.
 * Hovering shows a tooltip with the full label (it can be cut off), the value, and `description` if given.
 * loading: a skeleton instead of the value (e.g. while data loads).
 * Clickable with href (opens that page) or onClick (e.g. opens a modal): a light tint on hover, a ripple on click.
 * selected (true / false): the card is a choice, e.g. the list shown under the cards; the one picked is tinted.
 */
export default function StatCard({ label, value, icon, caption, description, loading = false, href, onClick, selected, sx }) {
    const clickable = Boolean(href || onClick);
    // a link or a button (with the ripple on click), or a plain tile
    const as = clickable ? { component: ButtonBase, focusRipple: true, ...(href ? { href, LinkComponent: Link } : { onClick }) } : { tabIndex: 0 };
    const tip = (
        <Box sx={{ py: 0.25 }}>
            <Box sx={{ fontWeight: 600 }}>
                {label}: {loading ? 'loading...' : value}
            </Box>
            {description && <Box sx={{ mt: 0.25, opacity: 0.85 }}>{description}</Box>}
            {clickable && <Box sx={{ mt: 0.5, fontWeight: 600 }}>{selected ? 'Click to show everything' : href ? 'Click to open' : 'Click for details'}</Box>}
        </Box>
    );

    return (
        <Tooltip title={tip} arrow placement="top" enterDelay={300}>
            <Paper
                {...as}
                aria-label={`${label}: ${loading ? 'loading' : value}${clickable ? (href ? ', open' : ', show details') : ''}`}
                aria-busy={loading || undefined}
                aria-pressed={onClick ? selected : undefined}
                aria-current={href && selected ? 'true' : undefined}
                variant="outlined"
                sx={[
                    {
                        px: 2,
                        py: 1.5,
                        borderRadius: '5px',
                        borderLeft: 3,
                        borderLeftColor: 'primary.main',
                        height: '100%',
                        // narrower than its label when the grid needs it (a phone): the label is cut off
                        minWidth: 0,
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                        gap: 1.5,
                        cursor: 'default',
                        '&:focus-visible': { outline: 2, outlineColor: 'primary.main', outlineOffset: 2 },
                    },
                    clickable && {
                        cursor: 'pointer',
                        width: '100%',
                        font: 'inherit',
                        color: 'inherit',
                        textAlign: 'left',
                        textDecoration: 'none',
                        // ButtonBase resets the border: the outline and the blue left edge again
                        border: 1,
                        borderColor: 'divider',
                        borderLeft: 3,
                        borderLeftColor: 'primary.main',
                        justifyContent: 'space-between',
                        transition: 'background-color 0.15s ease, border-color 0.15s ease',
                        '& .MuiTouchRipple-child': { bgcolor: 'primary.main' },
                    },
                    clickable &&
                        ((theme) => ({
                            '&:hover': { bgcolor: alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.12 : 0.05), borderColor: 'primary.main' },
                            '&:active': { bgcolor: alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.18 : 0.1) },
                        })),
                    selected && ((theme) => ({ borderColor: 'primary.main', bgcolor: alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.18 : 0.08) })),
                    ...(Array.isArray(sx) ? sx : [sx]),
                ]}
            >
                <Box sx={{ minWidth: 0 }}>
                    <Typography variant="caption" component="div" noWrap sx={{ color: 'text.secondary', fontWeight: 500 }}>
                        {label}
                    </Typography>
                    {loading ? (
                        <Skeleton variant="text" width={56} sx={{ fontSize: '1.125rem' }} />
                    ) : (
                        <Typography sx={{ fontWeight: 700, fontSize: '1.125rem', lineHeight: 1.3 }}>{value}</Typography>
                    )}
                    {caption && (
                        <Typography variant="caption" component="div" noWrap sx={{ color: 'text.secondary' }}>
                            {caption}
                        </Typography>
                    )}
                </Box>
                {icon && (
                    <Box
                        sx={(theme) => ({
                            width: 36,
                            height: 36,
                            flexShrink: 0,
                            borderRadius: '5px',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            color: 'primary.main',
                            bgcolor: alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.2 : 0.1),
                        })}
                    >
                        <Icon name={icon} className="h-5 w-5" />
                    </Box>
                )}
            </Paper>
        </Tooltip>
    );
}
