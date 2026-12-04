import { useFormBusy } from '@/Components/Forms/FormBusy';
import TextInput from '@/Components/Inputs/TextInput';
import Icon from '@/Components/Others/Icon';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import ButtonBase from '@mui/material/ButtonBase';
import IconButton from '@mui/material/IconButton';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Table from '@mui/material/Table';
import TableBody from '@mui/material/TableBody';
import TableCell from '@mui/material/TableCell';
import TableContainer from '@mui/material/TableContainer';
import TableHead from '@mui/material/TableHead';
import TableRow from '@mui/material/TableRow';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import { useEffect, useMemo, useState } from 'react';

/** An activity runs on at most this many days (the server's ActivityRequest::MAX_DAYS). */
export const MAX_DAYS = 31;

export const formatDate = (date) => {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};

/** Every date from `from` to `to` ('Y-m-d'), inclusive; at most MAX_DAYS + 1 (so a longer range can be refused). */
export function datesBetween(from, to) {
    if (!from || !to || to < from) {
        return [];
    }
    const dates = [];
    const cursor = new Date(`${from}T00:00:00`);
    const last = new Date(`${to}T00:00:00`);
    while (cursor <= last && dates.length <= MAX_DAYS) {
        dates.push(formatDate(cursor));
        cursor.setDate(cursor.getDate() + 1);
    }
    return dates;
}

/** "Mon, Dec 07" */
const dayName = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: '2-digit' });

/**
 * The schedule from an activity (its days) or empty: { multi, from, to, days: [{ date, startTime, endTime }] }.
 */
export function initialSchedule(activity) {
    const days = (activity?.schedule ?? []).map((day) => ({ date: day.date, startTime: day.start_time, endTime: day.end_time }));
    if (!days.length && activity?.start_date) {
        days.push({ date: activity.start_date.slice(0, 10), startTime: activity.start_date.slice(11, 16), endTime: (activity.end_date ?? '').slice(11, 16) });
    }
    return {
        multi: days.length > 1,
        from: days[0]?.date ?? '',
        to: days[days.length - 1]?.date ?? '',
        days: days.length ? days : [{ date: '', startTime: '', endTime: '' }],
    };
}

/** The days with a date (what is sent to the server: schedule[i][date|start_time|end_time]). */
export function scheduleDaysPayload(schedule) {
    return schedule.days.filter((day) => day.date).map((day) => ({ date: day.date, start_time: day.startTime, end_time: day.endTime }));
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
    const days = schedule.days.filter((day) => day.date);
    if (!days.length) {
        return null;
    }
    if (schedule.multi && days.length < 2) {
        return { tone: 'incomplete', text: 'Choose the first and the last day: an activity of several days needs at least two.' };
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
 * The days for a date range: dates already in the schedule keep their times, new ones get the times of the
 * first day (so "the same time every day" is the default).
 */
function daysForRange(schedule, from, to) {
    const existing = Object.fromEntries(schedule.days.filter((day) => day.date).map((day) => [day.date, day]));
    const template = schedule.days.find((day) => day.startTime || day.endTime) ?? { startTime: '', endTime: '' };
    const dates = datesBetween(from, to || from).slice(0, MAX_DAYS);

    return dates.map((date) => existing[date] ?? { date, startTime: template.startTime, endTime: template.endTime });
}

/**
 * Month calendar + the schedule: one day (date, start, end) or several days (first and last date, then a table
 * with every date and its own start and end time).
 * value: { multi, from, to, days: [{ date, startTime, endTime }] }; onChange receives the next value.
 * status: result of scheduleDaysStatus() or a forced message { tone, text }; errors: server messages for the schedule.
 * scheduleActivities only puts a dot on days that have other activities.
 */
export default function ScheduleCalendar({ value, onChange, scheduleActivities, status, errors = [] }) {
    const busy = useFormBusy();
    const todayValue = formatDate(new Date());
    const [month, setMonth] = useState(() => (value.from ? new Date(`${value.from}T00:00:00`) : new Date()));
    // several days: the next calendar click picks the first ('from') or the last ('to') day
    const [picking, setPicking] = useState('from');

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
            const first = value.days[0] ?? { date: value.from, startTime: '', endTime: '' };
            onChange({ multi: false, from: first.date, to: first.date, days: [first] });
        }
    };

    const pickDate = (date) => {
        if (!value.multi) {
            const day = value.days[0] ?? { startTime: '', endTime: '' };
            onChange({ ...value, from: date, to: date, days: [{ ...day, date }] });
            return;
        }
        // several days: first click = first day, second = last day (an earlier date starts over)
        if (picking === 'from' || !value.from || date < value.from) {
            setRange(date, date);
            setPicking('to');
        } else {
            setRange(value.from, date);
            setPicking('from');
        }
    };

    const setDay = (index, patch) => onChange({ ...value, days: value.days.map((day, position) => (position === index ? { ...day, ...patch } : day)) });

    /** The first day's times on every day. */
    const sameTimeEveryDay = () => {
        const [first] = value.days;
        onChange({ ...value, days: value.days.map((day) => ({ ...day, startTime: first.startTime, endTime: first.endTime })) });
    };

    /** Drops one day of the range (e.g. a weekend); the first and last day stay. */
    const removeDay = (index) => onChange({ ...value, days: value.days.filter((_, position) => position !== index) });

    const tooLong = value.multi && datesBetween(value.from, value.to).length > MAX_DAYS;
    const selectedDates = new Set(value.days.map((day) => day.date).filter(Boolean));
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
                        {picking === 'from' || !value.from ? 'Click the first day' : 'Now click the last day'}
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
                        // inside the range but taken out of the schedule (e.g. a weekend)
                        const skipped = value.multi && !selected && value.from && value.to && cell.dateValue > value.from && cell.dateValue < value.to;
                        const past = cell.dateValue < todayValue;
                        // other activities on that day (for information: activities may share a time)
                        const dot = 'warning.light';

                        return (
                            <ButtonBase
                                key={cell.dateValue}
                                disabled={past || busy}
                                onClick={() => pickDate(cell.dateValue)}
                                aria-pressed={selected}
                                sx={(theme) => ({
                                    position: 'relative',
                                    minHeight: 36,
                                    borderRadius: 2,
                                    fontSize: '0.875rem',
                                    color: past ? 'text.disabled' : selected ? 'primary.contrastText' : 'text.primary',
                                    bgcolor: selected ? 'primary.main' : skipped ? alpha(theme.palette.primary.main, 0.1) : 'transparent',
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
                    })}
                </Box>

                <Stack direction="row" spacing={2} useFlexGap sx={{ flexWrap: 'wrap', mt: 2 }}>
                    {[
                        ['primary.main', 'Selected'],
                        ['warning.light', 'Has other activities'],
                    ].map(([color, label]) => (
                        <Typography key={label} variant="caption" sx={{ color: 'text.secondary', display: 'inline-flex', alignItems: 'center', gap: 0.75 }}>
                            <Box component="span" sx={{ width: 8, height: 8, borderRadius: '50%', bgcolor: color }} />
                            {label}
                        </Typography>
                    ))}
                </Stack>
            </Paper>

            {value.multi ? (
                <>
                    {/* the range */}
                    <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', sm: 'repeat(2, 1fr)' }, gap: 2 }}>
                        <TextInput
                            id="activityDateFrom"
                            label="First day"
                            type="date"
                            required
                            value={value.from}
                            onChange={(event) => setRange(event.target.value, value.to && value.to >= event.target.value ? value.to : event.target.value)}
                            slotProps={{ inputLabel: { shrink: true }, htmlInput: { min: todayValue } }}
                        />
                        <TextInput
                            id="activityDateTo"
                            label="Last day"
                            type="date"
                            required
                            value={value.to}
                            onChange={(event) => setRange(value.from || event.target.value, event.target.value)}
                            slotProps={{ inputLabel: { shrink: true }, htmlInput: { min: value.from || todayValue } }}
                        />
                    </Box>

                    {tooLong && <Alert severity="error">An activity can run for at most {MAX_DAYS} days. Choose a shorter range.</Alert>}

                    {/* each date and its times */}
                    {value.days.some((day) => day.date) && (
                        <Paper variant="outlined" sx={{ overflow: 'hidden' }}>
                            <Box sx={{ px: 2, py: 1.25, display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 1, borderBottom: 1, borderColor: 'divider' }}>
                                <Typography sx={{ fontWeight: 600 }}>
                                    {value.days.length} {value.days.length === 1 ? 'day' : 'days'}
                                </Typography>
                                <Button
                                    size="small"
                                    onClick={sameTimeEveryDay}
                                    disabled={busy || value.days.length < 2 || !value.days[0]?.startTime || !value.days[0]?.endTime}
                                    startIcon={<Icon name="clock" className="h-4 w-4" />}
                                >
                                    Use Day 1&apos;s time for all
                                </Button>
                            </Box>
                            <TableContainer sx={{ maxHeight: 320 }}>
                                <Table size="small" stickyHeader aria-label="Schedule of each day">
                                    <TableHead>
                                        <TableRow>
                                            <TableCell sx={{ fontWeight: 600, width: 64 }}>Day</TableCell>
                                            <TableCell sx={{ fontWeight: 600 }}>Date</TableCell>
                                            <TableCell sx={{ fontWeight: 600, minWidth: 130 }}>Start time</TableCell>
                                            <TableCell sx={{ fontWeight: 600, minWidth: 130 }}>End time</TableCell>
                                            <TableCell sx={{ width: 48 }} />
                                        </TableRow>
                                    </TableHead>
                                    <TableBody>
                                        {value.days.map((day, index) => {
                                            const invalid = day.startTime && day.endTime && day.endTime <= day.startTime;
                                            return (
                                                <TableRow key={day.date} hover>
                                                    <TableCell sx={{ fontWeight: 700, color: 'primary.main' }}>{index + 1}</TableCell>
                                                    <TableCell sx={{ whiteSpace: 'nowrap' }}>{dayName(day.date)}</TableCell>
                                                    <TableCell>
                                                        <TextInput
                                                            id={`activityDay${index}Start`}
                                                            type="time"
                                                            required
                                                            value={day.startTime}
                                                            onChange={(event) => setDay(index, { startTime: event.target.value })}
                                                            slotProps={{ htmlInput: { 'aria-label': `Day ${index + 1} start time` } }}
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
                                                            slotProps={{ htmlInput: { 'aria-label': `Day ${index + 1} end time` } }}
                                                        />
                                                    </TableCell>
                                                    <TableCell align="right">
                                                        {/* the first and last day set the range: only days in between can be skipped */}
                                                        {index > 0 && index < value.days.length - 1 && (
                                                            <Tooltip title="Skip this day">
                                                                <IconButton size="small" onClick={() => removeDay(index)} disabled={busy} aria-label={`Skip day ${index + 1}`}>
                                                                    <Icon name="x" className="h-4 w-4" />
                                                                </IconButton>
                                                            </Tooltip>
                                                        )}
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
                <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', sm: 'repeat(3, 1fr)' }, gap: 2 }}>
                    <TextInput
                        id="activityDate"
                        label="Date"
                        type="date"
                        required
                        value={single.date}
                        onChange={(event) => pickDate(event.target.value)}
                        slotProps={{ inputLabel: { shrink: true }, htmlInput: { min: todayValue } }}
                    />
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
