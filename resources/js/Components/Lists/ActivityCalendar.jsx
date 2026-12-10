import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import ButtonBase from '@mui/material/ButtonBase';
import IconButton from '@mui/material/IconButton';
import Paper from '@mui/material/Paper';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import { datesOf } from '@/utils/schedule';
import { useMemo, useState } from 'react';

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

/** The colour of an activity: its creator's (an administrator, activity organizer or program head: users.color). */
const colorOf = (activity) => activity.organizer?.color ?? '#64748b';

/** The legend entry of an activity (ActivityController::calendarLegend): its creator's role, or the program head themselves. */
const legendKey = (activity) => (activity.organizer?.role === 'Program Head' ? `head-${activity.organizer.id}` : (activity.organizer?.role ?? null));

const STATUS = { active: 'Active', pending: 'Incoming', completed: 'Completed', cancelled: 'Cancelled' };

const DAY_MS = 86400000;

const ymd = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

const parse = (value) => {
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, month - 1, day);
};

/** Whole days from a to b (dates at midnight; rounded, so a daylight-saving hour does not matter). */
const daysBetween = (a, b) => Math.round((b - a) / DAY_MS);

/**
 * Each activity's days in runs of consecutive dates (a skipped date starts a new run):
 * [{ activity, days: [schedule day, ...] }].
 */
export function runsOf(list) {
    const runs = [];
    list.forEach((activity) => {
        const days = [...(activity.schedule ?? [])].sort((a, b) => String(a.start_iso).localeCompare(String(b.start_iso)));
        let run = null;
        days.forEach((day) => {
            const previous = run?.days[run.days.length - 1];
            // (a date can have several time slots)
            if (previous && daysBetween(parse(previous.date), parse(day.date)) <= 1) {
                run.days.push(day);
            } else {
                run = { activity, days: [day] };
                runs.push(run);
            }
        });
    });
    return runs;
}

/** The month to open at: this month, or the month of the next (else the last) activity when none falls in it. */
function startMonth(list) {
    const now = new Date();
    const thisMonth = ymd(now).slice(0, 7);
    const dates = list.flatMap((activity) => (activity.schedule ?? []).map((day) => day.date)).sort();
    if (dates.length === 0 || dates.some((date) => date.startsWith(thisMonth))) {
        return new Date(now.getFullYear(), now.getMonth(), 1);
    }
    const upcoming = dates.find((date) => date >= ymd(now)) ?? dates[dates.length - 1];
    return new Date(parse(upcoming).getFullYear(), parse(upcoming).getMonth(), 1);
}

/**
 * A week's bars: the part of each run inside the week, as { run, days, start (column 0-6), span, before, after, lane }
 * (before / after: the run goes on in the previous / next week). Each bar gets the first lane (row) free over its
 * columns, longer bars first.
 */
export function weekBars(runs, weekStart) {
    const weekEnd = new Date(weekStart.getFullYear(), weekStart.getMonth(), weekStart.getDate() + 6);
    const bars = [];
    runs.forEach((run) => {
        const days = run.days.filter((day) => {
            const date = parse(day.date);
            return date >= weekStart && date <= weekEnd;
        });
        if (days.length === 0) return;
        bars.push({
            run,
            days,
            start: daysBetween(weekStart, parse(days[0].date)),
            span: datesOf(days).length,
            before: days[0] !== run.days[0],
            after: days[days.length - 1] !== run.days[run.days.length - 1],
        });
    });

    bars.sort((a, b) => a.start - b.start || b.span - a.span || String(a.days[0].start_iso).localeCompare(String(b.days[0].start_iso)));
    const lanes = [];
    bars.forEach((bar) => {
        let lane = lanes.findIndex((end) => end < bar.start);
        if (lane === -1) lane = lanes.length;
        lanes[lane] = bar.start + bar.span - 1;
        bar.lane = lane;
    });
    return bars;
}

/** "Day 1–2", "Day 3" or nothing (a one-day activity). */
function dayRange(bar) {
    if (datesOf(bar.run.activity.schedule).length <= 1) return null;
    const first = bar.days[0].day;
    const last = bar.days[bar.days.length - 1].day;
    return first === last ? `Day ${first}` : `Day ${first}–${last}`;
}

/** One activity (its days in one week) as a bar over its columns. */
function ActivityBar({ bar }) {
    const { activity } = bar.run;
    const color = colorOf(activity);
    const first = bar.days[0];
    const last = bar.days[bar.days.length - 1];
    const status = first.status;
    const range = dayRange(bar);
    const time = `${first.start_display} – ${last.end_display}`;

    const tooltip = (
        <Box sx={{ py: 0.5 }}>
            <Typography sx={{ fontWeight: 700, fontSize: '0.8125rem' }}>
                {activity.title} · {activity.schedule_title}
            </Typography>
            {bar.days.map((day) => (
                <Typography key={day.slot} sx={{ fontSize: '0.75rem' }}>
                    {(activity.schedule ?? []).length > 1 ? `${day.label} · ` : ''}
                    {day.date_display} · {day.start_display} – {day.end_display} · {STATUS[day.status] ?? day.status}
                </Typography>
            ))}
            {(first.location || activity.location) && <Typography sx={{ fontSize: '0.75rem', opacity: 0.85 }}>{first.location || activity.location}</Typography>}
            {activity.organizer && (
                <Typography sx={{ fontSize: '0.75rem', opacity: 0.85 }}>Created by {activity.organizer.role ? `the ${activity.organizer.role}` : 'staff'}</Typography>
            )}
        </Box>
    );

    return (
        <Tooltip title={tooltip} placement="top" arrow disableInteractive>
            <Box
                component={Link}
                href={route('admin.activities.show', activity.id)}
                aria-label={`${activity.title}, ${activity.schedule_title}${range ? `, ${range}` : ''}, ${time}, ${STATUS[status] ?? status}`}
                sx={{
                    gridColumn: `${bar.start + 1} / span ${bar.span}`,
                    pointerEvents: 'auto',
                    gridRow: bar.lane + 2,
                    mx: 0.5,
                    // a bar that goes on into the previous / next week runs to the edge, square on that side
                    ml: bar.before ? 0 : 0.5,
                    mr: bar.after ? 0 : 0.5,
                    px: 1,
                    py: 0.5,
                    minWidth: 0,
                    display: 'flex',
                    alignItems: 'center',
                    gap: 1,
                    borderRadius: `${bar.before ? 0 : 6}px ${bar.after ? 0 : 6}px ${bar.after ? 0 : 6}px ${bar.before ? 0 : 6}px`,
                    borderLeft: bar.before ? 0 : 3,
                    borderColor: color,
                    bgcolor: alpha(color, 0.14),
                    color: 'text.primary',
                    textDecoration: 'none',
                    opacity: status === 'cancelled' ? 0.55 : 1,
                    transition: 'background-color 0.15s, box-shadow 0.15s',
                    '&:hover': { bgcolor: alpha(color, 0.24), boxShadow: `0 1px 3px ${alpha(color, 0.35)}` },
                    '&:focus-visible': { outline: `2px solid ${color}`, outlineOffset: 1 },
                }}
            >
                <Box sx={{ minWidth: 0, flex: 1 }}>
                    <Typography
                        component="span"
                        noWrap
                        sx={{ display: 'block', fontSize: '0.8125rem', fontWeight: 600, lineHeight: 1.35, textDecoration: status === 'cancelled' ? 'line-through' : 'none' }}
                    >
                        {bar.before && '← '}
                        {activity.title}
                        {bar.after && ' →'}
                    </Typography>
                    <Typography component="span" noWrap sx={{ display: 'block', fontSize: '0.6875rem', color: 'text.secondary', lineHeight: 1.35 }}>
                        {range ? `${range} · ` : ''}
                        {time}
                    </Typography>
                </Box>
                {/* the status, when the bar has room */}
                {bar.span > 1 && (
                    <Box
                        component="span"
                        sx={{
                            flexShrink: 0,
                            px: 0.75,
                            py: 0.125,
                            borderRadius: '4px',
                            fontSize: '0.625rem',
                            fontWeight: 700,
                            bgcolor: alpha(color, 0.18),
                            color: 'text.secondary',
                            textTransform: 'uppercase',
                            letterSpacing: '0.04em',
                        }}
                    >
                        {STATUS[status] ?? status}
                    </Box>
                )}
            </Box>
        </Tooltip>
    );
}

/**
 * The activities on a month calendar (the Activity Management page's calendar view), across the whole page width.
 * An activity is a bar over its days (one bar for consecutive days, split where a day is skipped and at the end of
 * a week), in the colour of whoever created it (their account's colour); hovering shows each day's time and place,
 * a click opens the activity. Previous / next month and Today move the month. legend: the colours by role, from
 * the server (ActivityController::calendarLegend): administrators, activity organizers, then each program head.
 * onPickDate(date): a click on a day (today or later) outside the bars, e.g. to create an activity on it.
 */
export default function ActivityCalendar({ list, legend = [], onPickDate = null, filter = null }) {
    // the legend filters the calendar: only the activities of the chosen entries (none chosen: all)
    const [shown, setShown] = useState([]);
    const toggle = (key) => setShown((current) => (current.includes(key) ? current.filter((item) => item !== key) : [...current, key]));
    const visible = useMemo(() => (shown.length ? list.filter((activity) => shown.includes(legendKey(activity))) : list), [list, shown]);

    const runs = useMemo(() => runsOf(visible), [visible]);
    const [month, setMonth] = useState(() => startMonth(list));
    const today = ymd(new Date());

    // the weeks shown, Sunday first, from the week of the 1st to the week of the last day
    const weeks = useMemo(() => {
        const first = new Date(month.getFullYear(), month.getMonth(), 1);
        const last = new Date(month.getFullYear(), month.getMonth() + 1, 0);
        const result = [];
        for (
            let start = new Date(first.getFullYear(), first.getMonth(), 1 - first.getDay());
            start <= last;
            start = new Date(start.getFullYear(), start.getMonth(), start.getDate() + 7)
        ) {
            const dates = Array.from({ length: 7 }, (_, index) => new Date(start.getFullYear(), start.getMonth(), start.getDate() + index));
            result.push({ start, dates, bars: weekBars(runs, start) });
        }
        return result;
    }, [month, runs]);

    const monthKey = ymd(month).slice(0, 7);
    const inMonth = visible.filter((activity) => (activity.schedule ?? []).some((day) => day.date.startsWith(monthKey))).length;
    const move = (by) => setMonth((current) => new Date(current.getFullYear(), current.getMonth() + by, 1));

    return (
        <Paper variant="outlined" sx={{ overflow: 'hidden', borderRadius: '12px' }}>
            <Box sx={{ px: { xs: 1.5, sm: 2.5 }, py: 2, display: 'flex', alignItems: 'center', gap: 1, flexWrap: 'wrap', borderBottom: 1, borderColor: 'divider' }}>
                <Box sx={{ mr: 'auto' }}>
                    <Typography variant="h6" component="h2" sx={{ fontWeight: 700, lineHeight: 1.3 }}>
                        {month.toLocaleDateString(undefined, { month: 'long', year: 'numeric' })}
                    </Typography>
                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                        {inMonth} {inMonth === 1 ? 'activity' : 'activities'} this month
                    </Typography>
                </Box>
                {/* the page's filters (school year, semester), before the month buttons */}
                {filter && <Box sx={{ display: 'flex', gap: 1.5, flexWrap: 'wrap', mr: 1 }}>{filter}</Box>}
                <Button size="small" variant="outlined" onClick={() => setMonth(new Date(new Date().getFullYear(), new Date().getMonth(), 1))}>
                    Today
                </Button>
                <Tooltip title="Previous month">
                    <IconButton onClick={() => move(-1)} aria-label="Previous month" size="small" sx={{ border: 1, borderColor: 'divider' }}>
                        <Icon name="chevronLeft" className="h-5 w-5" />
                    </IconButton>
                </Tooltip>
                <Tooltip title="Next month">
                    <IconButton onClick={() => move(1)} aria-label="Next month" size="small" sx={{ border: 1, borderColor: 'divider' }}>
                        <Icon name="chevronRight" className="h-5 w-5" />
                    </IconButton>
                </Tooltip>
            </Box>

            {/* the legend: each colour is the role of whoever created the activity; clicking entries filters the calendar */}
            <Box
                component="ul"
                aria-label="Legend"
                sx={{
                    m: 0,
                    px: { xs: 1.5, sm: 2.5 },
                    py: 1.25,
                    listStyle: 'none',
                    display: 'flex',
                    alignItems: 'center',
                    gap: { xs: 1, sm: 1.5 },
                    flexWrap: 'wrap',
                    borderBottom: 1,
                    borderColor: 'divider',
                }}
            >
                <Typography component="li" variant="caption" sx={{ color: 'text.secondary', fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.06em', mr: 0.5 }}>
                    Legend
                </Typography>
                {legend.length === 0 ? (
                    <Typography component="li" variant="caption" sx={{ color: 'text.secondary' }}>
                        Activities show in the colour of the role that created them.
                    </Typography>
                ) : (
                    legend.map((item) => {
                        const on = shown.includes(item.key);
                        // with a filter on, the entries left out are faded
                        const faded = shown.length > 0 && !on;
                        return (
                            <Box component="li" key={item.key} sx={{ display: 'flex' }}>
                                <ButtonBase
                                    onClick={() => toggle(item.key)}
                                    aria-pressed={on}
                                    aria-label={`${on ? 'Stop showing only' : 'Show only'} the activities of ${item.role}${item.label ? ` ${item.label}` : ''}`}
                                    sx={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        gap: 0.75,
                                        pl: 0.75,
                                        pr: 1.25,
                                        py: 0.375,
                                        borderRadius: '999px',
                                        bgcolor: alpha(item.colors[0], on ? 0.22 : 0.1),
                                        border: 1,
                                        borderColor: on ? item.colors[0] : alpha(item.colors[0], 0.3),
                                        opacity: faded ? 0.45 : 1,
                                        transition: 'background-color 0.15s, border-color 0.15s, opacity 0.15s',
                                        '&:hover': { bgcolor: alpha(item.colors[0], on ? 0.28 : 0.18), opacity: 1 },
                                        '&.Mui-focusVisible': { outline: `2px solid ${item.colors[0]}`, outlineOffset: 2 },
                                    }}
                                >
                                    {/* overlapping dots when the role has several colours (program heads) */}
                                    <Box sx={{ display: 'flex' }}>
                                        {item.colors.map((color, index) => (
                                            <Box
                                                key={color}
                                                sx={{
                                                    width: 12,
                                                    height: 12,
                                                    borderRadius: '50%',
                                                    bgcolor: color,
                                                    flexShrink: 0,
                                                    ml: index ? '-4px' : 0,
                                                    boxShadow: (theme) => `0 0 0 1.5px ${theme.palette.background.paper}`,
                                                }}
                                            />
                                        ))}
                                    </Box>
                                    <Typography variant="caption" sx={{ fontWeight: 600, color: 'text.primary' }}>
                                        {item.role}
                                    </Typography>
                                    {/* a program head: the programs they head (each program head has their own colour) */}
                                    {item.label && (
                                        <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                            {item.label}
                                        </Typography>
                                    )}
                                    {on && <Icon name="check" className="h-3.5 w-3.5" />}
                                </ButtonBase>
                            </Box>
                        );
                    })
                )}
                {shown.length > 0 ? (
                    <Box component="li" sx={{ display: 'flex' }}>
                        <Button size="small" onClick={() => setShown([])} sx={{ textTransform: 'none' }}>
                            Show all
                        </Button>
                    </Box>
                ) : (
                    legend.length > 0 && (
                        <Typography component="li" variant="caption" sx={{ color: 'text.secondary' }}>
                            Click one to show only its activities
                        </Typography>
                    )
                )}
                {/* the days that have passed */}
                <Box component="li" sx={{ ml: { sm: 'auto' }, display: 'flex', alignItems: 'center', gap: 0.75 }}>
                    <Box
                        component="span"
                        sx={(theme) => ({
                            width: 18,
                            height: 12,
                            borderRadius: '3px',
                            border: 1,
                            borderColor: 'divider',
                            backgroundImage: `repeating-linear-gradient(135deg, ${alpha(theme.palette.text.primary, 0.07)} 0 4px, transparent 4px 8px)`,
                        })}
                    />
                    <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                        Past days
                    </Typography>
                </Box>
            </Box>

            {/* scrolls sideways on phones rather than squeezing the days */}
            <Box sx={{ overflowX: 'auto' }}>
                <Box sx={{ minWidth: 760 }}>
                    <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(7, minmax(0, 1fr))', bgcolor: 'action.hover', borderBottom: 1, borderColor: 'divider' }}>
                        {WEEKDAYS.map((name) => (
                            <Typography
                                key={name}
                                variant="caption"
                                sx={{ px: 1.25, py: 1, fontWeight: 700, color: 'text.secondary', textTransform: 'uppercase', letterSpacing: '0.08em' }}
                            >
                                {name}
                            </Typography>
                        ))}
                    </Box>

                    {weeks.map((week) => (
                        <Box key={ymd(week.start)} sx={{ position: 'relative', borderBottom: 1, borderColor: 'divider', '&:last-of-type': { borderBottom: 0 } }}>
                            {/* the days behind the bars: their borders, the other month's days shaded, today tinted; a day from today
                                on is a button (onPickDate), with a + on hover */}
                            <Box sx={{ position: 'absolute', inset: 0, display: 'grid', gridTemplateColumns: 'repeat(7, minmax(0, 1fr))' }}>
                                {week.dates.map((date, index) => {
                                    const key = ymd(date);
                                    const pickable = Boolean(onPickDate) && key >= today;
                                    return (
                                        <Box
                                            key={key}
                                            component={pickable ? ButtonBase : 'div'}
                                            {...(pickable
                                                ? {
                                                      onClick: () => onPickDate(key),
                                                      'aria-label': `Create an activity on ${date.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })}`,
                                                  }
                                                : { 'aria-hidden': true })}
                                            sx={(theme) => ({
                                                display: 'block',
                                                position: 'relative',
                                                width: '100%',
                                                height: '100%',
                                                borderRadius: 0,
                                                borderRight: index < 6 ? 1 : 0,
                                                borderColor: 'divider',
                                                bgcolor:
                                                    key === today
                                                        ? alpha(theme.palette.primary.main, 0.06)
                                                        : date.getMonth() !== month.getMonth()
                                                          ? alpha(theme.palette.text.primary, 0.025)
                                                          : 'transparent',
                                                // a past day: grey stripes
                                                backgroundImage:
                                                    key < today
                                                        ? `repeating-linear-gradient(135deg, ${alpha(theme.palette.text.primary, 0.07)} 0 4px, transparent 4px 8px)`
                                                        : 'none',
                                                cursor: pickable ? 'pointer' : 'default',
                                                '& .add-hint': { opacity: 0 },
                                                ...(pickable && {
                                                    '&:hover': { bgcolor: alpha(theme.palette.primary.main, 0.08) },
                                                    '&:hover .add-hint, &.Mui-focusVisible .add-hint': { opacity: 1 },
                                                    '&.Mui-focusVisible': { outline: `2px solid ${theme.palette.primary.main}`, outlineOffset: -2 },
                                                }),
                                            })}
                                        >
                                            {pickable && (
                                                <Box
                                                    className="add-hint"
                                                    component="span"
                                                    aria-hidden="true"
                                                    sx={{
                                                        position: 'absolute',
                                                        top: 8,
                                                        right: 8,
                                                        display: 'inline-flex',
                                                        alignItems: 'center',
                                                        gap: 0.25,
                                                        px: 0.75,
                                                        py: 0.25,
                                                        borderRadius: '6px',
                                                        fontSize: '0.6875rem',
                                                        fontWeight: 700,
                                                        color: 'primary.main',
                                                        bgcolor: 'background.paper',
                                                        border: 1,
                                                        borderColor: 'primary.main',
                                                        transition: 'opacity 0.15s',
                                                    }}
                                                >
                                                    <Icon name="plus" className="h-3 w-3" /> Add
                                                </Box>
                                            )}
                                        </Box>
                                    );
                                })}
                            </Box>

                            {/* the dates, then a row (lane) per bar that overlaps another */}
                            <Box
                                sx={{
                                    position: 'relative',
                                    // clicks fall through to the day behind, except on the bars
                                    pointerEvents: 'none',
                                    display: 'grid',
                                    gridTemplateColumns: 'repeat(7, minmax(0, 1fr))',
                                    rowGap: 0.5,
                                    minHeight: { xs: 118, lg: 136 },
                                    alignContent: 'start',
                                    pb: 1,
                                }}
                            >
                                {week.dates.map((date, index) => {
                                    const key = ymd(date);
                                    const isToday = key === today;
                                    const outside = date.getMonth() !== month.getMonth();
                                    return (
                                        <Box key={key} sx={{ gridColumn: index + 1, gridRow: 1, px: 1, pt: 0.75, pb: 0.25 }}>
                                            <Box
                                                component="span"
                                                sx={{
                                                    minWidth: 28,
                                                    height: 28,
                                                    px: 0.5,
                                                    borderRadius: '14px',
                                                    display: 'inline-grid',
                                                    placeItems: 'center',
                                                    fontSize: '0.8125rem',
                                                    fontWeight: isToday ? 700 : 600,
                                                    color: isToday ? 'primary.contrastText' : outside ? 'text.disabled' : 'text.primary',
                                                    bgcolor: isToday ? 'primary.main' : 'transparent',
                                                }}
                                            >
                                                {date.getDate() === 1 ? date.toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) : date.getDate()}
                                            </Box>
                                        </Box>
                                    );
                                })}
                                {week.bars.map((bar) => (
                                    <ActivityBar key={`${bar.run.activity.id}-${bar.days[0].date}`} bar={bar} />
                                ))}
                            </Box>
                        </Box>
                    ))}
                </Box>
            </Box>
        </Paper>
    );
}
