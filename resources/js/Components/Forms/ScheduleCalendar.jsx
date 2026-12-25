import { useFormBusy } from '@/Components/Forms/FormBusy';
import { twoColumns } from '@/Components/Forms/ActivityFields';
import ScheduleActivities, { ActivityTooltip, activityText } from '@/Components/Forms/ScheduleActivities';
import ScheduleDays from '@/Components/Forms/ScheduleDays';
import Icon from '@/Components/Others/Icon';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import ButtonBase from '@mui/material/ButtonBase';
import FormControlLabel from '@mui/material/FormControlLabel';
import IconButton from '@mui/material/IconButton';
import Paper from '@mui/material/Paper';
import Tooltip from '@mui/material/Tooltip';
import Stack from '@mui/material/Stack';
import Switch from '@mui/material/Switch';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import Typography from '@mui/material/Typography';
import useMediaQuery from '@mui/material/useMediaQuery';
import { alpha } from '@mui/material/styles';
import { useEffect, useMemo, useState } from 'react';
import { DEFAULT_REGISTRATION_MINUTES, datesOf, dayTitle } from '@/utils/schedule';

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

/** The sections of these ids, from the programs' own ([{ id, program_id, year_level }]). */
export function sectionRows(programs, ids) {
    const wanted = new Set((ids ?? []).map(Number));
    return (programs ?? []).flatMap((program) =>
        (program.sections ?? [])
            .filter((section) => wanted.has(Number(section.id)))
            .map((section) => ({ id: Number(section.id), program_id: Number(program.id), year_level: Number(section.year_level) })),
    );
}

/** The section ids an audience has for a program's year level (none: all of its students). */
const sectionsOf = (sections, programId, level) =>
    (sections ?? []).filter((section) => Number(section.program_id) === programId && Number(section.year_level) === level).map((section) => Number(section.id));

/**
 * The year levels of a program two audiences ({ yearLevels, sections }) share (the server's Sections::sharedLevels): either
 * takes all of its students, or both have a section in common.
 */
export function sharedLevels(programId, one, two) {
    const levelsOf = (audience) => (audience.yearLevels?.length ? audience.yearLevels.map(Number) : ALL_LEVELS);
    return levelsOf(one)
        .filter((level) => levelsOf(two).includes(level))
        .filter((level) => {
            const mine = sectionsOf(one.sections, programId, level);
            const theirs = sectionsOf(two.sections, programId, level);
            return !mine.length || !theirs.length || mine.some((id) => theirs.includes(id));
        });
}

/** Some student can be in both audiences ({ programIds, yearLevels, sections }). */
export function shareStudents(one, two) {
    return one.programIds.some((id) => two.programIds.includes(id) && sharedLevels(Number(id), one, two).length > 0);
}

/**
 * First come, first served (the server's App\Support\AudienceConflicts): on a day, an activity may only be for the
 * year levels of its programs that no other activity covers that day (different sections of a year level do not clash).
 * For each of `dates` that clashes with the audience ({ programIds: [...], yearLevels: [] = every year level, sections }),
 * what takes it and what is still open: { [date]: { titles: [...], open: [year levels], text } }. Cancelled days do not count.
 */
export function audienceClashes(scheduleActivities, dates, audience) {
    if (!audience || !audience.programIds?.length) {
        return {};
    }
    const mine = audience.programIds.map(Number);
    const wanted = new Set(dates);
    const result = {};

    scheduleActivities.forEach((entry) => {
        const date = entry.date ?? entry.start?.slice(0, 10);
        if (!wanted.has(date) || entry.status === 'cancelled') return;
        const theirPrograms = entry.program_ids?.length ? entry.program_ids.map(Number) : null; // null: every program
        const shared = theirPrograms ? mine.filter((id) => theirPrograms.includes(id)) : mine;
        if (!shared.length) return;
        const theirLevels = entry.year_levels?.length ? entry.year_levels.map(Number) : ALL_LEVELS;
        const theirs = { yearLevels: entry.year_levels ?? [], sections: entry.sections ?? [] };

        const day = (result[date] ??= { titles: [], taken: new Set(), byProgram: {}, clash: false });
        shared.forEach((id) => {
            // (a year level only some of whose sections they have is still open)
            theirLevels
                .filter((level) => !sectionsOf(theirs.sections, id, level).length)
                .forEach((level) => {
                    day.taken.add(level);
                    (day.byProgram[id] ??= new Set()).add(level);
                });
            if (sharedLevels(id, audience, theirs).length) {
                day.clash = true;
                if (!day.titles.includes(entry.title)) day.titles.push(entry.title);
            }
        });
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

/**
 * The year levels already taken on any of `dates` for any of `programIds` (by other activities; cancelled days do not
 * count): { [year level]: [titles] }. The Students' year levels are disabled for them (first come, first served).
 */
export function takenYearLevels(scheduleActivities, dates, programIds) {
    const wanted = new Set(dates);
    const mine = (programIds ?? []).map(Number);
    const taken = {};
    if (!mine.length || !wanted.size) {
        return taken;
    }
    scheduleActivities.forEach((entry) => {
        const date = entry.date ?? entry.start?.slice(0, 10);
        if (!wanted.has(date) || entry.status === 'cancelled') return;
        const theirPrograms = entry.program_ids?.length ? entry.program_ids.map(Number) : null; // null: every program
        const shared = theirPrograms ? mine.filter((id) => theirPrograms.includes(id)) : mine;
        if (!shared.length) return;
        // a year level they have only some sections of stays open
        (entry.year_levels?.length ? entry.year_levels.map(Number) : ALL_LEVELS)
            .filter((level) => shared.some((id) => !sectionsOf(entry.sections, id, level).length))
            .forEach((level) => {
                const titles = (taken[level] ??= []);
                if (!titles.includes(entry.title)) titles.push(entry.title);
            });
    });
    return taken;
}

/** The days it is held on (the dated ones; a date with several time slots has an entry for each). */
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

/** 'sat' for a Saturday, 'sun' for a Sunday, null for a weekday. */
const weekendDay = (date) => ({ 6: 'sat', 0: 'sun' })[new Date(`${date}T00:00:00`).getDay()] ?? null;

/**
 * Whether a date of the range is kept, by schedule.weekends: true (Saturdays and Sundays), 'sat' (Saturdays only),
 * 'sun' (Sundays only) or false (neither).
 */
const keepsDate = (weekends, date) => {
    const day = weekendDay(date);
    return !day || weekends === true || weekends === undefined || weekends === day;
};

/** The weekends setting for the days held: true unless the range has a Saturday or Sunday not held. */
function weekendsOf(from, to, days) {
    const inRange = new Set(datesBetween(from, to).map(weekendDay).filter(Boolean));
    const held = new Set(days.map((day) => weekendDay(day.date)).filter(Boolean));
    if ([...inRange].every((day) => held.has(day))) {
        return true;
    }
    return held.size ? [...held][0] : false;
}

/** "Wednesday, December 9, 2026" */
const longDate = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });

/** "Mon, Dec 07" */
const dayName = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: '2-digit' });

/**
 * The schedule from an activity (its days) or empty: { multi, from, to, days: [{ date, session, startTime, endTime, registrationMinutes }] }
 * (session: the time slot of the date, 1 unless it has several; registrationMinutes: Time In opens this long before).
 * Several days: the days it runs, every date from the first to the last (weekends: which of its Saturdays and Sundays
 * are held, see keepsDate).
 */
export function initialSchedule(activity) {
    const days = (activity?.schedule ?? []).map((day) => ({
        date: day.date,
        session: day.session ?? 1,
        startTime: day.start_time,
        endTime: day.end_time,
        registrationMinutes: day.registration_minutes ?? DEFAULT_REGISTRATION_MINUTES,
    }));
    if (!days.length && activity?.start_date) {
        days.push({ ...emptyDay(activity.start_date.slice(0, 10)), startTime: activity.start_date.slice(11, 16), endTime: (activity.end_date ?? '').slice(11, 16) });
    }
    const from = days[0]?.date ?? '';
    const to = days[days.length - 1]?.date ?? '';

    return {
        multi: from !== to,
        from,
        to,
        weekends: weekendsOf(from, to, days),
        days: days.length ? days : [emptyDay()],
    };
}

const emptyDay = (date = '') => ({ date, session: 1, startTime: '', endTime: '', registrationMinutes: DEFAULT_REGISTRATION_MINUTES });

/** The days it is held on (what is sent to the server: schedule[i][date|session|start_time|end_time|registration_minutes]). */
export function scheduleDaysPayload(schedule) {
    return heldDays(schedule).map((day) => ({
        date: day.date,
        session: day.session,
        start_time: day.startTime,
        end_time: day.endTime,
        registration_minutes: day.registrationMinutes,
    }));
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
    const dates = datesOf(days);
    if (dates.length > MAX_DAYS) {
        return { tone: 'error', text: `An activity can run on at most ${MAX_DAYS} days. Choose a shorter range or switch off some days.` };
    }
    if (schedule.multi && dates.length < 2) {
        return { tone: 'incomplete', text: 'Choose the first and the last day: an activity of several days is held on at least two.' };
    }

    for (const day of days) {
        const label = days.length > 1 ? `${dayTitle(day, days)} (${dayName(day.date)})` : null;
        if (!day.startTime || !day.endTime) {
            return days.length > 1 ? { tone: 'incomplete', text: `${label}: set its start and end time.` } : null;
        }
        const status = scheduleStatus({ start: `${day.date}T${day.startTime}`, end: `${day.date}T${day.endTime}` });
        if (status && status.tone !== 'ok') {
            return label ? { ...status, text: `${label}: ${status.text}` } : status;
        }
    }

    return { tone: 'ok', text: dates.length > 1 ? `Schedule set for all ${dates.length} days.` : 'Schedule set.' };
}

/**
 * The days for a date range (every date from the first to the last, leaving out the Saturdays and/or Sundays
 * that schedule.weekends leaves out): dates already in the schedule keep their times, new ones get the times (and time slots)
 * of the first day (the same every day by default).
 */
function daysForRange(schedule, from, to) {
    const template = schedule.days.find((day) => day.startTime || day.endTime) ?? schedule.days[0] ?? emptyDay();
    const slots = schedule.days.length ? schedule.days.filter((day) => day.date === template.date) : [template];
    const dates = datesBetween(from, to || from)
        .slice(0, MAX_RANGE_DAYS)
        .filter((date) => keepsDate(schedule.weekends, date));

    return dates.flatMap((date) => {
        const existing = date ? schedule.days.filter((day) => day.date === date) : [];
        return existing.length ? existing : slots.map((slot) => ({ ...slot, date }));
    });
}

/** "09:30" plus some minutes, on the same day (23:59 at most). */
const addMinutes = (time, minutes) => {
    const [hour, minute] = time.split(':').map(Number);
    const total = Math.min(hour * 60 + minute + minutes, 23 * 60 + 59);
    return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
};

const minutesBetween = (start, end) => (new Date(`2000-01-01T${end}`) - new Date(`2000-01-01T${start}`)) / 60000;

/**
 * The days with one more time slot on this date. A day that runs over noon is split there (8:00-17:00 becomes
 * 8:00-12:00 and 13:00-17:00); after a slot that ends around noon the new one is the afternoon; else it follows the
 * last one, as long as it (9:00-10:00, then 10:00-11:00).
 */
export function addSession(days, date) {
    const same = days.filter((day) => day.date === date);
    const last = same.reduce((latest, day) => (day.endTime > latest.endTime ? day : latest), same[0]);
    const timed = last.startTime && last.endTime > last.startTime;
    const overNoon = same.length === 1 && timed && last.startTime < '12:00' && last.endTime > '13:00';
    let times = ['', ''];
    if (overNoon) {
        times = ['13:00', last.endTime];
    } else if (timed && last.endTime >= '11:30' && last.endTime <= '13:00') {
        times = ['13:00', '17:00'];
    } else if (timed && last.endTime < '23:00') {
        times = [last.endTime, addMinutes(last.endTime, minutesBetween(last.startTime, last.endTime))];
    }
    const added = { date, session: Math.max(...same.map((day) => Number(day.session))) + 1, startTime: times[0], endTime: times[1], registrationMinutes: last.registrationMinutes };
    const at = days.indexOf(same[same.length - 1]);

    return [...days.slice(0, at + 1).map((day) => (overNoon && day === last ? { ...day, endTime: '12:00' } : day)), added, ...days.slice(at + 1)];
}

/**
 * Month calendar + the schedule: one day (date, start, end) or several days (first and last date, then every
 * date with its own times). A date can have several time slots ("Add another session"), each its own Time In and Time Out,
 * e.g. for different students (ScheduleDays: openDate, onOpenDate, onCopy and students are passed on to it).
 * children: what is shown under the days (a note); options: above them (the students).
 * value: { multi, from, to, days: [{ date, session, startTime, endTime }] }; onChange receives the next value.
 * status: result of scheduleDaysStatus() or a forced message { tone, text }; errors: server messages for the schedule.
 * scheduleActivities puts a dot on days that have other activities (listed under the calendar, and in the day's tooltip); with `audience` ({ programIds, yearLevels }), a
 * day already taken for it (audienceClashes: first come, first served) is marked (it needs other students).
 */
export default function ScheduleCalendar({
    value,
    onChange,
    scheduleActivities,
    status,
    errors = [],
    audience = null,
    options = null,
    children,
    openDate,
    onOpenDate,
    onCopy,
    students = null,
}) {
    const busy = useFormBusy();
    const wide = useMediaQuery((theme) => theme.breakpoints.up('lg'));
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
            const first = heldDays(value)[0] ?? value.days[0] ?? emptyDay(value.from);
            onChange({ multi: false, from: first.date, to: first.date, days: value.days.filter((day) => day.date === first.date) });
        }
    };

    const pickDate = (date) => {
        if (!value.multi) {
            onChange({ ...value, from: date, to: date, days: (value.days.length ? value.days : [emptyDay()]).map((day) => ({ ...day, date })) });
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

    // several days: add or leave out the range's Saturdays and Sundays
    const setWeekends = (weekends) => {
        const next = { ...value, weekends };
        onChange({ ...next, days: daysForRange(next, value.from, value.to) });
    };

    const setDay = (index, patch) => onChange({ ...value, days: value.days.map((day, position) => (position === index ? { ...day, ...patch } : day)) });

    const held = heldDays(value);
    const dates = datesOf(held);
    const selectedDates = new Set(dates);
    const single = value.days[0] ?? emptyDay();
    const onPicked = scheduleActivities.filter((entry) => selectedDates.has(entry.date));
    const pickedClashes = audienceClashes(scheduleActivities, dates, audience);
    const rangeWeekend = value.multi ? new Set(datesBetween(value.from, value.to).map(weekendDay).filter(Boolean)) : new Set();
    const hasWeekend = rangeWeekend.size > 0;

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
                    <ToggleButton value={false} sx={{ px: 2, textTransform: 'none', fontWeight: 600, whiteSpace: 'nowrap' }}>
                        One day
                    </ToggleButton>
                    <ToggleButton value={true} sx={{ px: 2, textTransform: 'none', fontWeight: 600, whiteSpace: 'nowrap' }}>
                        Several days
                    </ToggleButton>
                </ToggleButtonGroup>
            </Box>

            <Box sx={twoColumns()}>
                <Stack spacing={2}>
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
                                // already taken for these students: it can be picked, then needs other students
                                const clash = clashes[cell.dateValue];

                                const button = (
                                    <ButtonBase
                                        key={cell.dateValue}
                                        disabled={past || busy}
                                        onClick={() => pickDate(cell.dateValue)}
                                        aria-pressed={selected}
                                        aria-label={
                                            cell.dayActivities.length
                                                ? `${cell.dateValue}: ${clash ? `${clash.text}. ` : ''}${cell.dayActivities.map(activityText).join('; ')}`
                                                : undefined
                                        }
                                        sx={(theme) => ({
                                            width: '100%',
                                            position: 'relative',
                                            minHeight: 36,
                                            borderRadius: 2,
                                            fontSize: '0.875rem',
                                            color: past ? 'text.disabled' : selected ? 'primary.contrastText' : clash ? 'error.main' : 'text.primary',
                                            bgcolor: selected ? (clash ? 'error.main' : 'primary.main') : clash && !past ? alpha(theme.palette.error.main, 0.1) : 'transparent',
                                            '&.Mui-disabled': { color: past ? 'text.disabled' : undefined },
                                            // a past date (it cannot be picked): grey stripes
                                            backgroundImage:
                                                past && !selected
                                                    ? `repeating-linear-gradient(135deg, ${alpha(theme.palette.text.primary, 0.07)} 0 4px, transparent 4px 8px)`
                                                    : 'none',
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

                                // what is on that day and for whom, and when it is taken what is still open
                                return cell.dayActivities.length && !past ? (
                                    <Tooltip key={cell.dateValue} title={<ActivityTooltip entries={cell.dayActivities} note={clash?.text} />} arrow>
                                        <Box component="span" sx={{ display: 'flex' }}>
                                            {button}
                                        </Box>
                                    </Tooltip>
                                ) : (
                                    button
                                );
                            })}
                        </Box>

                        <Stack direction="row" spacing={2} useFlexGap sx={{ flexWrap: 'wrap', rowGap: 0.5, mt: 1.5 }}>
                            {[['primary.main', 'Selected'], ['warning.light', 'Has activities'], ...(audience ? [['error.main', 'Taken for these students']] : [])].map(
                                ([color, label]) => (
                                    <Typography key={label} variant="caption" sx={{ color: 'text.secondary', display: 'inline-flex', alignItems: 'center', gap: 0.75 }}>
                                        <Box component="span" sx={{ width: 8, height: 8, borderRadius: '50%', bgcolor: color }} />
                                        {label}
                                    </Typography>
                                ),
                            )}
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
                                Past
                            </Typography>
                        </Stack>
                    </Paper>
                    <ScheduleActivities
                        key={formatDate(month).slice(0, 7)}
                        id="activityScheduleOthers"
                        title={`${onPicked.length ? 'Other activities' : 'Activities'} in ${month.toLocaleDateString(undefined, { month: 'long', year: 'numeric' })}`}
                        entries={cells.flatMap((cell) => (cell && cell.dateValue >= todayValue && !selectedDates.has(cell.dateValue) ? cell.dayActivities : []))}
                        limit={wide ? 6 : 3}
                        clashes={clashes}
                    />
                </Stack>

                <Stack spacing={2}>
                    {/* what was picked on the calendar */}
                    <Typography variant="body2" sx={{ color: value.from ? 'text.primary' : 'text.secondary', fontWeight: value.from ? 600 : 400 }}>
                        {!value.multi
                            ? single.date
                                ? longDate(single.date)
                                : 'Pick the date on the calendar.'
                            : !value.from
                              ? 'Pick the first and the last day on the calendar.'
                              : value.to && value.to !== value.from
                                ? `${longDate(value.from)} – ${longDate(value.to)} (${dates.length} days)`
                                : `${longDate(value.from)} (now click the last day)`}
                    </Typography>

                    {/* only when the range takes in a Saturday or a Sunday */}
                    {hasWeekend && (
                        <FormControlLabel
                            control={
                                <Switch
                                    size="small"
                                    checked={value.weekends === true || value.weekends === undefined || rangeWeekend.has(value.weekends)}
                                    onChange={(event) => setWeekends(event.target.checked)}
                                    disabled={busy}
                                />
                            }
                            label="Include Saturdays and Sundays"
                            slotProps={{ typography: { variant: 'body2' } }}
                        />
                    )}

                    {/* the range has both: which of them */}
                    {hasWeekend && rangeWeekend.size === 2 && value.weekends !== false && (
                        <ToggleButtonGroup
                            exclusive
                            size="small"
                            color="primary"
                            value={value.weekends === true || value.weekends === undefined ? 'both' : value.weekends}
                            onChange={(_, pick) => pick && setWeekends(pick === 'both' ? true : pick)}
                            disabled={busy}
                            aria-label="Which weekend days"
                        >
                            {[
                                ['both', 'Both'],
                                ['sat', 'Saturdays only'],
                                ['sun', 'Sundays only'],
                            ].map(([key, label]) => (
                                <ToggleButton key={key} value={key} sx={{ px: 1.5, textTransform: 'none', fontWeight: 600, whiteSpace: 'nowrap' }}>
                                    {label}
                                </ToggleButton>
                            ))}
                        </ToggleButtonGroup>
                    )}

                    {/* what is already on the picked dates (of any month) */}
                    {onPicked.length > 0 && (
                        <ScheduleActivities
                            id="activitySchedulePicked"
                            title={dates.length > 1 ? 'Already on these days' : 'Already on this day'}
                            entries={onPicked}
                            limit={3}
                            clashes={pickedClashes}
                            showDates={dates.length > 1}
                        />
                    )}

                    {options}

                    {(!value.multi || held.length > 0) && (
                        <ScheduleDays
                            days={value.multi ? held : value.days}
                            multi={value.multi}
                            onChange={setDay}
                            onAdd={(date) => onChange({ ...value, days: addSession(value.days, date) })}
                            onRemove={(index) => onChange({ ...value, days: value.days.filter((_, position) => position !== index) })}
                            onCopy={onCopy}
                            openDate={openDate}
                            onOpenDate={onOpenDate}
                            students={students}
                        />
                    )}

                    {children}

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
            </Box>
        </Stack>
    );
}
