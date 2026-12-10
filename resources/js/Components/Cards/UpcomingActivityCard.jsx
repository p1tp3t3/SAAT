import Icon from '@/Components/Others/Icon';
import StatusChip from '@/Components/Others/StatusChip';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import List from '@mui/material/List';
import ListItemButton from '@mui/material/ListItemButton';
import Paper from '@mui/material/Paper';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import { useEffect, useMemo, useState } from 'react';

/** "in 2d", "in 3h", "in 12m"; detailed: "in 2d 4h", "in 3h 10m". */
function startsIn(ms, detailed = false) {
    const minutes = Math.max(1, Math.round(ms / 60000));
    const days = Math.floor(minutes / 1440);
    const hours = Math.floor((minutes % 1440) / 60);
    const mins = minutes % 60;
    if (days) return detailed ? `in ${days}d ${hours}h` : `in ${days}d`;
    if (hours) return detailed ? `in ${hours}h ${mins}m` : `in ${hours}h`;
    return `in ${mins}m`;
}

/** The next activity, large: its poster (or a dated banner), countdown, schedule, place and a button. */
function Hero({ activity, now }) {
    const running = isRunning(activity, now);
    const start = Date.parse(activity.start_iso ?? '');
    const startDate = Number.isNaN(start) ? null : new Date(start);
    const schedule = [
        activity.start_day,
        activity.start_time + (activity.end_time ? ` – ${activity.end_day === activity.start_day ? activity.end_time : `${activity.end_day} ${activity.end_time}`}` : ''),
    ].join(' · ');

    return (
        <Box sx={{ p: 2 }}>
            {activity.poster_url ? (
                <Box
                    component="img"
                    src={activity.poster_url}
                    alt={`Poster: ${activity.title}`}
                    sx={{ display: 'block', width: '100%', maxHeight: 360, objectFit: 'contain', borderRadius: '5px', bgcolor: 'action.hover' }}
                />
            ) : (
                <Box
                    aria-hidden
                    sx={(theme) => ({
                        aspectRatio: '16 / 7',
                        borderRadius: '5px',
                        display: 'grid',
                        placeContent: 'center',
                        textAlign: 'center',
                        color: 'primary.main',
                        bgcolor: alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.16 : 0.08),
                    })}
                >
                    <Typography sx={{ fontSize: 13, fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.08em' }}>
                        {startDate ? startDate.toLocaleString('en', { month: 'long' }) : 'Upcoming'}
                    </Typography>
                    <Typography sx={{ fontSize: 40, fontWeight: 700, lineHeight: 1.1 }}>{startDate ? startDate.getDate() : ''}</Typography>
                </Box>
            )}

            <Box sx={{ mt: 1.75 }}>
                <StatusChip
                    label={running ? 'Happening now' : Number.isNaN(start) ? 'Scheduled' : `Starts ${startsIn(start - now, true)}`}
                    tone={running ? 'success' : 'primary'}
                />
            </Box>
            <Typography sx={{ fontWeight: 700, fontSize: '1.0625rem', lineHeight: 1.3, mt: 1 }}>{activity.title}</Typography>
            {activity.schedule_title && (
                <Typography variant="body2" sx={{ color: 'text.secondary', mt: 0.25 }}>
                    {activity.schedule_title}
                </Typography>
            )}
            <Box sx={{ mt: 0.75, display: 'grid', gap: 0.5, color: 'text.secondary' }}>
                <Typography variant="body2" sx={{ display: 'flex', alignItems: 'center', gap: 0.75 }}>
                    <Icon name="calendar" className="h-4 w-4 shrink-0" />
                    {schedule}
                </Typography>
                {activity.location && (
                    <Typography variant="body2" sx={{ display: 'flex', alignItems: 'center', gap: 0.75 }}>
                        <Icon name="location" className="h-4 w-4 shrink-0" />
                        {activity.location}
                    </Typography>
                )}
            </Box>
            <Button fullWidth variant="contained" component={Link} href={route('participant.activities.show', activity.id)} sx={{ mt: 1.75 }}>
                View Activity
            </Button>
        </Box>
    );
}

const isRunning = (activity, now) => {
    const start = activity.start_iso ? Date.parse(activity.start_iso) : null;
    const end = activity.end_iso ? Date.parse(activity.end_iso) : null;
    return activity.status === 'active' || (start !== null && start <= now && (end === null || end > now));
};

/** The poster as a thumbnail, or the start date as a small calendar tile. */
function DateTile({ activity }) {
    const size = { width: 44, height: 44, flexShrink: 0, borderRadius: '5px' };

    if (activity.poster_url) {
        return <Box component="img" src={activity.poster_url} alt="" sx={{ ...size, objectFit: 'cover' }} />;
    }

    const start = activity.start_iso ? new Date(activity.start_iso) : null;
    return (
        <Box
            sx={(theme) => ({
                ...size,
                display: 'grid',
                placeContent: 'center',
                textAlign: 'center',
                color: 'primary.main',
                bgcolor: alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.16 : 0.08),
            })}
        >
            <Typography sx={{ fontSize: 10, fontWeight: 700, lineHeight: 1.2, textTransform: 'uppercase' }}>
                {start ? start.toLocaleString('en', { month: 'short' }) : '—'}
            </Typography>
            <Typography sx={{ fontSize: 16, fontWeight: 700, lineHeight: 1.1 }}>{start ? start.getDate() : ''}</Typography>
        </Box>
    );
}

/**
 * Participant dashboard and scanner: the activity running now or coming up next as a hero (with its poster), then the next
 * few as a simple list. Uses the open / pending activities the dashboard already has; finished ones are left out.
 */
export default function UpcomingActivityCard({ activities, limit = 4, title = 'Upcoming Activities', empty = 'No upcoming activities right now.', sx }) {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const timer = setInterval(() => setNow(Date.now()), 30000);
        return () => clearInterval(timer);
    }, []);

    const upcoming = useMemo(
        () =>
            activities
                .filter((activity) => {
                    const end = activity.end_iso ? Date.parse(activity.end_iso) : null;
                    return ['pending', 'active'].includes(activity.status) && (end === null || end > now);
                })
                .sort((a, b) => (Date.parse(a.start_iso ?? '') || Infinity) - (Date.parse(b.start_iso ?? '') || Infinity)),
        [activities, now],
    );

    return (
        <Paper sx={[{ overflow: 'hidden', boxShadow: 2, height: '100%', display: 'flex', flexDirection: 'column' }, ...(Array.isArray(sx) ? sx : [sx])]}>
            <Box sx={{ px: 3, py: 2, borderBottom: 1, borderColor: 'divider' }}>
                <Typography variant="h6" component="h2" sx={{ fontWeight: 600, fontSize: '1rem' }}>
                    {title}
                </Typography>
            </Box>

            {!upcoming.length ? (
                <Box sx={{ flex: 1, px: 3, py: 4, display: 'grid', placeItems: 'center', textAlign: 'center', color: 'text.secondary' }}>
                    <Box>
                        <Icon name="calendar" className="mx-auto h-7 w-7" />
                        <Typography variant="body2" sx={{ mt: 1 }}>
                            {empty}
                        </Typography>
                    </Box>
                </Box>
            ) : (
                <>
                    <Hero activity={upcoming[0]} now={now} />
                    <List disablePadding sx={{ borderTop: upcoming.length > 1 ? 1 : 0, borderColor: 'divider' }}>
                        {upcoming.slice(1, limit).map((activity, index) => {
                            const running = isRunning(activity, now);
                            const start = Date.parse(activity.start_iso ?? '');

                            return (
                                <ListItemButton
                                    key={activity.id}
                                    component={Link}
                                    href={route('participant.activities.show', activity.id)}
                                    sx={{ px: 3, py: 1.5, gap: 1.5, borderTop: index ? 1 : 0, borderColor: 'divider' }}
                                >
                                    <DateTile activity={activity} />
                                    <Box sx={{ minWidth: 0, flex: 1 }}>
                                        <Typography variant="body2" sx={{ fontWeight: 600 }} noWrap>
                                            {activity.title}
                                        </Typography>
                                        <Typography variant="caption" sx={{ color: 'text.secondary', display: 'block' }} noWrap>
                                            {[activity.start_time, activity.location].filter(Boolean).join(' · ')}
                                        </Typography>
                                    </Box>
                                    {running ? (
                                        <StatusChip label="Now" tone="success" />
                                    ) : (
                                        <Typography variant="caption" sx={{ color: 'text.secondary', whiteSpace: 'nowrap' }}>
                                            {Number.isNaN(start) ? '' : startsIn(start - now)}
                                        </Typography>
                                    )}
                                </ListItemButton>
                            );
                        })}
                    </List>
                </>
            )}
        </Paper>
    );
}
