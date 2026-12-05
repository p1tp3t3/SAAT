import { useFormBusy } from '@/Components/Forms/FormBusy';
import TextInput from '@/Components/Inputs/TextInput';
import Icon from '@/Components/Others/Icon';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import ButtonBase from '@mui/material/ButtonBase';
import IconButton from '@mui/material/IconButton';
import InputAdornment from '@mui/material/InputAdornment';
import Paper from '@mui/material/Paper';
import Tooltip from '@mui/material/Tooltip';
import Stack from '@mui/material/Stack';
import Table from '@mui/material/Table';
import TableBody from '@mui/material/TableBody';
import TableCell from '@mui/material/TableCell';
import TableContainer from '@mui/material/TableContainer';
import TableHead from '@mui/material/TableHead';
import TableRow from '@mui/material/TableRow';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import { useEffect, useMemo, useState } from 'react';

/** An activity runs on at most this many days (the server's ActivityRequest::MAX_DAYS). */
export const MAX_DAYS = 31;

/** How many dates a range lists at most (a longer one is refused by scheduleDaysStatus: MAX_DAYS). */
export const MAX_RANGE_DAYS = 184;

const YEAR_LEVELS = { 1: '1st Year', 2: '2nd Year', 3: '3rd Year', 4: '4th Year' };
const ALL_LEVELS = [1, 2, 3, 4];

/** "1st Year, 2nd Year", or "every year level" */
const levelsText = (levels) =>
    levels.length === ALL_LEVELS.length
        ? 'every year level'
        : [...levels]
              .sort()
              .map((level) => YEAR_LEVELS[level])
              .join(', ');

/**
 * First come, first served (the server's App\Support\AudienceConflicts): on a day, an activity may only be for the
 * year levels of its programs that no other activity covers that day. For each of `dates` that clashes with the
 * audience ({ programIds: [...], yearLevels: [] = every year level }), what takes it and what is still open:
 * { [date]: { titles: [...], open: [year levels], text } }. Cancelled days do not count.
 */
export function audienceClashes(scheduleActivities, dates, audience) {
    if (!audience || !audience.programIds?.length) {
        return {};
    }
    const mine = audience.programIds.map(Number);
    const myLevels = audience.yearLevels?.length ? audience.yearLevels.map(Number) : ALL_LEVELS;
    const wanted = new Set(dates);
    const result = {};

    scheduleActivities.forEach((entry) => {
        const date = entry.date ?? entry.start?.slice(0, 10);
        if (!wanted.has(date) || entry.status === 'cancelled') return;
        const theirPrograms = entry.program_ids?.length ? entry.program_ids.map(Number) : null; // null: every program
        const shared = theirPrograms ? mine.filter((id) => theirPrograms.includes(id)) : mine;
        if (!shared.length) return;
        const theirLevels = entry.year_levels?.length ? entry.year_levels.map(Number) : ALL_LEVELS;

        const day = (result[date] ??= { titles: [], taken: new Set(), byProgram: {}, clash: false });
        theirLevels.forEach((level) => day.taken.add(level));
        shared.forEach((id) => theirLevels.forEach((level) => (day.byProgram[id] ??= new Set()).add(level)));
        if (myLevels.some((level) => theirLevels.includes(level))) {
            day.clash = true;
            if (!day.titles.includes(entry.title)) day.titles.push(entry.title);
        }
    });

    return Object.fromEntries(
        Object.entries(result)
            .filter(([, day]) => day.clash)
            .map(([date, day]) => {
                const open = ALL_LEVELS.filter((level) => !day.taken.has(level));
                // the programs with every year level taken that day
                const full = Object.values(day.byProgram).filter((levels) => levels.size === ALL_LEVELS.length).length;
                const rest = open.length
                    ? `. Still open: ${levelsText(open)}`
                    : full === mine.length
                      ? '. No year level is open'
                      : `. Every year level of ${full === 1 ? 'one of these programs is' : `${full} of these programs are`} taken: leave ${full === 1 ? 'it' : 'them'} out or choose another date`;
                const text = `Taken by ${day.titles.map((title) => `“${title}”`).join(', ')}${rest}`;
                return [date, { titles: day.titles, open, text }];
            }),
    );
}

/** The days it is held on (the dated ones). */
export const heldDays = (schedule) => schedule.days.filter((day) => day.date);

export const formatDate = (date) => {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};

/** Every date from `from` to `to` ('Y-m-d'), inclusive; at most MAX_RANGE_DAYS + 1 (so a longer range can be refused). */
export function datesBetween(from, to) {
    if (!from || !to || to < from) {
        return [];
    }
    const dates = [];
    const cursor = new Date(`${from}T00:00:00`);
    const last = new Date(`${to}T00:00:00`);
    while (cursor <= last && dates.length <= MAX_RANGE_DAYS) {
        dates.push(formatDate(cursor));
        cursor.setDate(cursor.getDate() + 1);
    }
    return dates;
}

/** What a day of the table is found by: "Mon, Dec 07", "Monday, December 7, 2026", "2026-12-07", "12/07/2026". */
const daySearchText = (day) => {
    const date = new Date(`${day.date}T00:00:00`);
    return [dayName(day.date), date.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }), day.date, date.toLocaleDateString()]
        .join(' ')
        .toLowerCase();
};

/** "Wednesday, December 9, 2026" */
const longDate = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });

/** "Mon, Dec 07" */
const dayName = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: '2-digit' });

/**
 * The schedule from an activity (its days) or empty: { multi, from, to, days: [{ date, startTime, endTime }] }.
 * Several days: the days it runs, every date from the first to the last.
 */
export function initialSchedule(activity) {
    const days = (activity?.schedule ?? []).map((day) => ({ date: day.date, startTime: day.start_time, endTime: day.end_time }));
    if (!days.length && activity?.start_date) {
        days.push({ date: activity.start_date.slice(0, 10), startTime: activity.start_date.slice(11, 16), endTime: (activity.end_date ?? '').slice(11, 16) });
    }
    const from = days[0]?.date ?? '';
    const to = days[days.length - 1]?.date ?? '';

    return {
        multi: days.length > 1,
        from,
        to,
        days: days.length ? days : [{ date: '', startTime: '', endTime: '' }],
    };
}

/** The days it is held on (what is sent to the server: schedule[i][date|start_time|end_time]). */
export function scheduleDaysPayload(schedule) {
    return heldDays(schedule).map((day) => ({ date: day.date, start_time: day.startTime, end_time: day.endTime }));
}

/**
 * Schedule state for a start/end pair on one day: the end must be after the start. Activities may share a time
 * (several can run at once), so other activities are not checked.
 */
export function scheduleStatus({ start, end }) {
    if (!start || !end) {
        return null;
    }

    if (new Date(end) <= new Date(start)) {
        return { tone: 'error', text: 'End time must be after the start time.' };
    }

    return { tone: 'ok', text: 'Schedule set.' };
}

/**
 * The whole schedule's state: every day needs both times and ends after it starts.
 * Names the first day with a problem ("Day 2 (Tue, Dec 08): ...").
 * tone 'error': something that does not make sense (an end before its start), shown right away;
 * 'incomplete': still being filled in, shown only when the user tries to go on; 'ok': nothing to show.
 */
export function scheduleDaysStatus(schedule) {
    const days = heldDays(schedule);
    if (!days.length) {
        return null;
    }
    if (days.length > MAX_DAYS) {
        return { tone: 'error', text: `An activity can run on at most ${MAX_DAYS} days. Choose a shorter range or switch off some days.` };
    }
    if (schedule.multi && days.length < 2) {
        return { tone: 'incomplete', text: 'Choose the first and the last day: an activity of several days is held on at least two.' };
    }

    for (const [index, day] of days.entries()) {
        const label = days.length > 1 ? `Day ${index + 1} (${dayName(day.date)})` : null;
        if (!day.startTime || !day.endTime) {
            return days.length > 1 ? { tone: 'incomplete', text: `${label}: set its start and end time.` } : null;
        }
        const status = scheduleStatus({ start: `${day.date}T${day.startTime}`, end: `${day.date}T${day.endTime}` });
        if (status && status.tone !== 'ok') {
            return label ? { ...status, text: `${label}: ${status.text}` } : status;
        }
    }

    return { tone: 'ok', text: days.length > 1 ? `Schedule set for all ${days.length} days.` : 'Schedule set.' };
}

/**
 * The days for a date range (every date from the first to the last): dates already in the schedule keep their
 * times, new ones get the times of the first day (the same time every day by default).
 */
function daysForRange(schedule, from, to) {
    const existing = Object.fromEntries(schedule.days.filter((day) => day.date).map((day) => [day.date, day]));
    const template = schedule.days.find((day) => day.startTime || day.endTime) ?? { startTime: '', endTime: '' };
    const dates = datesBetween(from, to || from).slice(0, MAX_RANGE_DAYS);

    return dates.map((date) => existing[date] ?? { date, startTime: template.startTime, endTime: template.endTime });
}

/**
 * Month calendar + the schedule: one day (date, start, end) or several days (first and last date, then a table
 * with every date and its own start and end time).
 * value: { multi, from, to, days: [{ date, startTime, endTime }] }; onChange receives the next value.
 * status: result of scheduleDaysStatus() or a forced message { tone, text }; errors: server messages for the schedule.
 * scheduleActivities puts a dot on days that have other activities; with `audience` ({ programIds, yearLevels }), a
 * day already taken for it (audienceClashes: first come, first served) is marked and cannot be picked.
 */
export default function ScheduleCalendar({ value, onChange, scheduleActivities, status, errors = [], audience = null }) {
    const busy = useFormBusy();
    const todayValue = formatDate(new Date());
    const [month, setMonth] = useState(() => (value.from ? new Date(`${value.from}T00:00:00`) : new Date()));
    // several days: the next calendar click picks the first ('from') or the last ('to') day; once both are
    // picked ('done'), a click starts a new range from that day
    const [picking, setPicking] = useState(() => (value.multi && value.from && value.to !== value.from ? 'done' : 'from'));

    useEffect(() => {
        if (value.from) {
            setMonth(new Date(`${value.from}T00:00:00`));
        }
        // Only follow the date when it is first filled in.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const cells = useMemo(() => {
        const year = month.getFullYear();
        const monthIndex = month.getMonth();
        const firstDay = new Date(year, monthIndex, 1).getDay();
        const total = new Date(year, monthIndex + 1, 0).getDate();
        const list = Array.from({ length: firstDay }, () => null);

        for (let day = 1; day <= total; day += 1) {
            const dateValue = formatDate(new Date(year, monthIndex, day));
            const dayActivities = scheduleActivities.filter((activity) => activity.start.slice(0, 10) <= dateValue && activity.end.slice(0, 10) >= dateValue);
            list.push({ day, dateValue, dayActivities });
        }

        return list;
    }, [month, scheduleActivities]);

    // the days of this month already taken for the activity's programs and year levels
    const clashes = useMemo(
        () =>
            audienceClashes(
                scheduleActivities,
                cells.filter(Boolean).map((cell) => cell.dateValue),
                audience,
            ),
        [cells, scheduleActivities, audience],
    );

    const shiftMonth = (delta) => {
        const now = new Date();
        if (delta < 0 && month.getFullYear() === now.getFullYear() && month.getMonth() === now.getMonth()) {
            return;
        }
        const next = new Date(month);
        next.setMonth(next.getMonth() + delta);
        setMonth(next);
    };

    // ---- changes

    const setRange = (from, to) => {
        const next = { ...value, from, to };
        onChange({ ...next, days: daysForRange(value, from, to) });
    };

    const setMode = (multi) => {
        if (multi === null || multi === value.multi) {
            return;
        }
        setPicking(multi ? 'to' : 'from');
        if (multi) {
            // keep the day already chosen as the first day
            onChange({ ...value, multi: true, to: value.from, days: daysForRange(value, value.from, value.from) });
        } else {
            const first = heldDays(value)[0] ?? value.days[0] ?? { date: value.from, startTime: '', endTime: '' };
            onChange({ multi: false, from: first.date, to: first.date, days: [first] });
        }
    };

    const pickDate = (date) => {
        if (!value.multi) {
            const day = value.days[0] ?? { startTime: '', endTime: '' };
            onChange({ ...value, from: date, to: date, days: [{ ...day, date }] });
            return;
        }
        // several days: first click = first day, second = last day (an earlier date, or a click once both are
        // picked, starts over from that day)
        if (picking === 'to' && value.from && date >= value.from) {
            setRange(value.from, date);
            setPicking(date === value.from ? 'to' : 'done');
        } else {
            setRange(date, date);
            setPicking('to');
        }
    };

    const setDay = (index, patch) => onChange({ ...value, days: value.days.map((day, position) => (position === index ? { ...day, ...patch } : day)) });

    /** The first day's times on every day. */
    const sameTimeEveryDay = () => {
        const [first] = heldDays(value);
        onChange({ ...value, days: value.days.map((day) => ({ ...day, startTime: first.startTime, endTime: first.endTime })) });
    };

    const held = heldDays(value);
    // the days table can be searched (a range can list months of dates)
    const [dayQuery, setDayQuery] = useState('');
    const dayTerm = dayQuery.trim().toLowerCase();
    const shown = (day) => !dayTerm || daySearchText(day).includes(dayTerm);
    const shownCount = held.filter(shown).length;
    const selectedDates = new Set(held.map((day) => day.date));
    const single = value.days[0] ?? { date: '', startTime: '', endTime: '' };

    return (
        <Stack spacing={2.5}>
            <Box sx={{ display: 'flex', alignItems: { xs: 'flex-start', sm: 'center' }, justifyContent: 'space-between', gap: 2, flexDirection: { xs: 'column', sm: 'row' } }}>
                <Box>
                    <Typography sx={{ fontWeight: 600, fontSize: '1rem' }} variant="h6">
                        Schedule
                    </Typography>
                    <Typography sx={{ color: 'text.secondary' }} variant="body2">
                        {value.multi ? 'Pick the first and the last day, then set the time of each day.' : 'Choose the date, start time and end time.'}
                    </Typography>
                </Box>
                <ToggleButtonGroup exclusive size="small" color="primary" value={value.multi} onChange={(_, multi) => setMode(multi)} disabled={busy} aria-label="How many days">
                    <ToggleButton value={false} sx={{ px: 2, textTransform: 'none', fontWeight: 600 }}>
                        One day
                    </ToggleButton>
                    <ToggleButton value={true} sx={{ px: 2, textTransform: 'none', fontWeight: 600 }}>
                        Several days
                    </ToggleButton>
                </ToggleButtonGroup>
            </Box>

            <Paper variant="outlined" sx={{ p: 2, bgcolor: 'action.hover' }}>
                <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 1, mb: 2 }}>
                    <IconButton
                        disabled={busy}
                        onClick={() => shiftMonth(-1)}
                        aria-label="Previous month"
                        size="small"
                        sx={{ border: 1, borderColor: 'divider', bgcolor: 'background.paper' }}
                    >
                        <Icon name="chevronLeft" className="h-5 w-5" />
                    </IconButton>
                    <Typography sx={{ fontWeight: 600 }}>{month.toLocaleDateString(undefined, { month: 'long', year: 'numeric' })}</Typography>
                    <IconButton
                        disabled={busy}
                        onClick={() => shiftMonth(1)}
                        aria-label="Next month"
                        size="small"
                        sx={{ border: 1, borderColor: 'divider', bgcolor: 'background.paper' }}
                    >
                        <Icon name="chevronRight" className="h-5 w-5" />
                    </IconButton>
                </Box>

                {value.multi && (
                    <Typography variant="caption" sx={{ display: 'block', mb: 1, textAlign: 'center', color: 'primary.main', fontWeight: 600 }}>
                        {picking === 'from' || !value.from ? 'Click the first day' : picking === 'to' ? 'Now click the last day' : 'Click a day to start a new range'}
                    </Typography>
                )}

                <Box className="calendar-days" sx={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', gap: 0.5, textAlign: 'center' }}>
                    {['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map((day) => (
                        <Typography key={day} variant="caption" sx={{ fontWeight: 600, color: 'text.secondary', py: 0.5 }}>
                            {day}
                        </Typography>
                    ))}
                    {cells.map((cell, index) => {
                        if (!cell) {
                            return <span key={`blank-${index}`} />;
                        }

                        const selected = selectedDates.has(cell.dateValue);
                        const past = cell.dateValue < todayValue;
                        // other activities on that day (for information: activities may share a time)
                        const dot = 'warning.light';
                        // already taken for these programs and year levels: not for this activity (unless it already has it)
                        const clash = clashes[cell.dateValue];
                        const blocked = Boolean(clash) && !selected;

                        const button = (
                            <ButtonBase
                                key={cell.dateValue}
                                disabled={past || busy || blocked}
                                onClick={() => pickDate(cell.dateValue)}
                                aria-pressed={selected}
                                aria-label={clash ? `${cell.dateValue}: ${clash.text}` : undefined}
                                sx={(theme) => ({
                                    width: '100%',
                                    position: 'relative',
                                    minHeight: 36,
                                    borderRadius: 2,
                                    fontSize: '0.875rem',
                                    color: past ? 'text.disabled' : selected ? 'primary.contrastText' : clash ? 'error.main' : 'text.primary',
                                    bgcolor: selected ? (clash ? 'error.main' : 'primary.main') : clash && !past ? alpha(theme.palette.error.main, 0.1) : 'transparent',
                                    textDecoration: blocked && !past ? 'line-through' : 'none',
                                    '&.Mui-disabled': { color: past ? 'text.disabled' : clash ? 'error.main' : undefined },
                                    // a past date (it cannot be picked): grey stripes
                                    backgroundImage:
                                        past && !selected ? `repeating-linear-gradient(135deg, ${alpha(theme.palette.text.primary, 0.07)} 0 4px, transparent 4px 8px)` : 'none',
                                    '&:hover': { bgcolor: selected ? 'primary.dark' : alpha(theme.palette.primary.main, 0.12) },
                                })}
                            >
                                {cell.day}
                                {cell.dayActivities.length > 0 && (
                                    <Box
                                        component="span"
                                        sx={{
                                            position: 'absolute',
                                            bottom: 4,
                                            left: '50%',
                                            width: 6,
                                            height: 6,
                                            ml: '-3px',
                                            borderRadius: '50%',
                                            bgcolor: selected ? 'common.white' : dot,
                                        }}
                                    />
                                )}
                            </ButtonBase>
                        );

                        // a taken day says by what, and what is still open (a disabled button gets no hover: the span does)
                        return clash && !past ? (
                            <Tooltip key={cell.dateValue} title={clash.text} arrow>
                                <Box component="span" sx={{ display: 'flex' }}>
                                    {button}
                                </Box>
                            </Tooltip>
                        ) : (
                            button
                        );
                    })}
                </Box>

                <Stack direction="row" spacing={2} useFlexGap sx={{ flexWrap: 'wrap', mt: 2 }}>
                    {[
                        ['primary.main', 'Selected'],
                        ['warning.light', 'Has other activities'],
                        ...(audience ? [['error.main', 'Taken for these programs and year levels (first come, first served)']] : []),
                    ].map(([color, label]) => (
                        <Typography key={label} variant="caption" sx={{ color: 'text.secondary', display: 'inline-flex', alignItems: 'center', gap: 0.75 }}>
                            <Box component="span" sx={{ width: 8, height: 8, borderRadius: '50%', bgcolor: color }} />
                            {label}
                        </Typography>
                    ))}
                    <Typography variant="caption" sx={{ color: 'text.secondary', display: 'inline-flex', alignItems: 'center', gap: 0.75 }}>
                        <Box
                            component="span"
                            sx={(theme) => ({
                                width: 14,
                                height: 10,
                                borderRadius: '2px',
                                border: 1,
                                borderColor: 'divider',
                                backgroundImage: `repeating-linear-gradient(135deg, ${alpha(theme.palette.text.primary, 0.07)} 0 4px, transparent 4px 8px)`,
                            })}
                        />
                        Past dates (cannot be picked)
                    </Typography>
                </Stack>
            </Paper>

            {value.multi ? (
                <>
                    {/* the range, picked on the calendar above */}
                    <Typography variant="body2" sx={{ color: value.from ? 'text.primary' : 'text.secondary', fontWeight: value.from ? 600 : 400 }}>
                        {value.from
                            ? value.to && value.to !== value.from
                                ? `${longDate(value.from)} – ${longDate(value.to)}`
                                : `${longDate(value.from)} (now click the last day)`
                            : 'Pick the first and the last day on the calendar.'}
                    </Typography>

                    {/* each date and its times */}
                    {value.days.some((day) => day.date) && (
                        <Paper variant="outlined" sx={{ overflow: 'hidden' }}>
                            <Box sx={{ px: 2, py: 1.25, display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 1, borderBottom: 1, borderColor: 'divider' }}>
                                <Typography sx={{ fontWeight: 600 }}>
                                    {held.length} {held.length === 1 ? 'day' : 'days'}
                                </Typography>
                                <Stack direction="row" spacing={0.5} useFlexGap sx={{ flexWrap: 'wrap', justifyContent: 'flex-end' }}>
                                    <Button
                                        size="small"
                                        onClick={sameTimeEveryDay}
                                        disabled={busy || held.length < 2 || !held[0]?.startTime || !held[0]?.endTime}
                                        startIcon={<Icon name="clock" className="h-4 w-4" />}
                                    >
                                        Use Day 1&apos;s time for all
                                    </Button>
                                </Stack>
                            </Box>
                            <Box sx={{ px: 2, py: 1.25, borderBottom: 1, borderColor: 'divider' }}>
                                <TextInput
                                    id="activityDaySearch"
                                    size="small"
                                    value={dayQuery}
                                    onChange={(event) => setDayQuery(event.target.value)}
                                    placeholder="Search days (e.g. Dec 10, Monday)"
                                    sx={{ width: { xs: '100%', sm: 340 } }}
                                    slotProps={{
                                        htmlInput: { 'aria-label': 'Search days' },
                                        input: {
                                            startAdornment: (
                                                <InputAdornment position="start">
                                                    <Icon name="search" className="h-4 w-4" />
                                                </InputAdornment>
                                            ),
                                            endAdornment: dayQuery && (
                                                <InputAdornment position="end">
                                                    <IconButton size="small" edge="end" aria-label="Clear search" onClick={() => setDayQuery('')}>
                                                        <Icon name="x" className="h-4 w-4" />
                                                    </IconButton>
                                                </InputAdornment>
                                            ),
                                        },
                                    }}
                                />
                            </Box>
                            <TableContainer sx={{ maxHeight: 320 }}>
                                <Table size="small" stickyHeader aria-label="Schedule of each day">
                                    <TableHead>
                                        <TableRow>
                                            <TableCell sx={{ fontWeight: 600, width: 64 }}>Day</TableCell>
                                            <TableCell sx={{ fontWeight: 600 }}>Date</TableCell>
                                            <TableCell sx={{ fontWeight: 600, minWidth: 130 }}>Start time</TableCell>
                                            <TableCell sx={{ fontWeight: 600, minWidth: 130 }}>End time</TableCell>
                                        </TableRow>
                                    </TableHead>
                                    <TableBody>
                                        {shownCount === 0 && (
                                            <TableRow>
                                                <TableCell colSpan={4} sx={{ color: 'text.secondary', textAlign: 'center', py: 3 }}>
                                                    No days match “{dayQuery.trim()}”.
                                                </TableCell>
                                            </TableRow>
                                        )}
                                        {value.days.map((day, index) => {
                                            if (!day.date || !shown(day)) {
                                                return null;
                                            }
                                            const invalid = day.startTime && day.endTime && day.endTime <= day.startTime;
                                            return (
                                                <TableRow key={day.date} hover>
                                                    <TableCell sx={{ fontWeight: 700, color: 'primary.main' }}>{held.indexOf(day) + 1}</TableCell>
                                                    <TableCell sx={{ whiteSpace: 'nowrap' }}>{dayName(day.date)}</TableCell>
                                                    <TableCell>
                                                        <TextInput
                                                            id={`activityDay${index}Start`}
                                                            type="time"
                                                            required
                                                            value={day.startTime}
                                                            onChange={(event) => setDay(index, { startTime: event.target.value })}
                                                            slotProps={{ htmlInput: { 'aria-label': `${dayName(day.date)} start time` } }}
                                                        />
                                                    </TableCell>
                                                    <TableCell>
                                                        <TextInput
                                                            id={`activityDay${index}End`}
                                                            type="time"
                                                            required
                                                            value={day.endTime}
                                                            error={Boolean(invalid)}
                                                            onChange={(event) => setDay(index, { endTime: event.target.value })}
                                                            slotProps={{ htmlInput: { 'aria-label': `${dayName(day.date)} end time` } }}
                                                        />
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                </Table>
                            </TableContainer>
                        </Paper>
                    )}
                </>
            ) : (
                <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)' }, gap: 2 }}>
                    {/* the date is picked on the calendar above */}
                    <Typography variant="body2" sx={{ gridColumn: '1 / -1', color: single.date ? 'text.primary' : 'text.secondary', fontWeight: single.date ? 600 : 400 }}>
                        {single.date ? longDate(single.date) : 'Pick the date on the calendar.'}
                    </Typography>
                    <TextInput
                        id="activityStartTime"
                        label="Start Time"
                        type="time"
                        required
                        value={single.startTime}
                        onChange={(event) => setDay(0, { startTime: event.target.value })}
                        slotProps={{ inputLabel: { shrink: true } }}
                    />
                    <TextInput
                        id="activityEndTime"
                        label="End Time"
                        type="time"
                        required
                        value={single.endTime}
                        onChange={(event) => setDay(0, { endTime: event.target.value })}
                        slotProps={{ inputLabel: { shrink: true } }}
                    />
                </Box>
            )}

            {errors.map((error) => (
                <Alert key={error} severity="error">
                    {error}
                </Alert>
            ))}

            {/* only a problem: nothing while the schedule is fine or still being filled in */}
            {status?.tone === 'error' && (
                <Alert id="activityScheduleStatus" severity="error" role="alert">
                    {status.text}
                </Alert>
            )}
        </Stack>
    );
}
