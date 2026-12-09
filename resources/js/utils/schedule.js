/**
 * An activity's schedule: its days, where a date can have several time slots (session 1, 2, ...), each with its own times,
 * participants, QR code, place and attendance (the server's App\Models\ActivitySchedule).
 */

/** A date has at most this many time slots (ActivitySchedule::MAX_SESSIONS). */
export const MAX_SESSIONS = 8;

/** Registration (Time In) opens this many minutes before a day's (time slot's) start: the choices (ActivitySchedule::REGISTRATION_MINUTES). */
export const REGISTRATION_MINUTES = [15, 30];

export const DEFAULT_REGISTRATION_MINUTES = 30;

/** Timing in from the start is late, for this many minutes; after that Time In is closed: absent (Attendance::LATE_MINUTES). */
export const LATE_MINUTES = 15;

/** What a day is found by: "2026-12-17", or for its other time slots "2026-12-17-2" (ActivitySchedule::slotOf). */
export const slotOf = ({ date, session = 1 }) => (Number(session) > 1 ? `${date}-${Number(session)}` : date);

/** "08:00" as "8:00 AM" */
export const shortTime = (time) => new Date(`2000-01-01T${time}`).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });

/** The different dates of these days, in order. */
export const datesOf = (days = []) => [...new Set(days.map((day) => day.date))].sort();

/** The date and the time slots are said differently: "each day", or "each time slot" when a date has several. */
export const eachDay = (days = []) => (datesOf(days).length < days.length ? 'each time slot' : 'each day');

/** "Different each day (see schedule)" / "Different each time slot (see schedule)" */
export const differs = (days = [], where = 'see schedule') => `Different ${eachDay(days)} (${where})`;

/** When registration opens is not the same for all of these days (from the server). */
export const registrationDiffers = (days = []) => new Set(days.map((day) => day.registration_minutes)).size > 1;

/** "Opens 30 min before the start, late from the start, absent after 15 min": an activity's (from the server). */
export const registrationText = ({ schedule = [], late_minutes: late }, where) =>
    `${registrationDiffers(schedule) ? differs(schedule, where) : `Opens ${schedule[0]?.registration_minutes ?? DEFAULT_REGISTRATION_MINUTES} min before the start`}, late from the start, absent after ${late} min`;

/** "2 days", "2 days, 4 time slots" */
export function scheduleCount(days = []) {
    const dates = datesOf(days).length;
    const text = `${dates} ${dates === 1 ? 'day' : 'days'}`;
    return dates < days.length ? `${text}, ${days.length} time slots` : text;
}

/** The time slot's name on its date: "Morning" / "Afternoon" (one before noon, one after), else "Session 1"; '' for a date with one. */
export function sessionName(day, days) {
    const same = days.filter((item) => item.date === day.date).sort((a, b) => String(a.startTime).localeCompare(String(b.startTime)));
    if (same.length < 2) {
        return '';
    }
    const index = same.findIndex((item) => slotOf(item) === slotOf(day));
    const halves = same.length === 2 && same[0].startTime && same[0].startTime < '12:00' && same[1].startTime >= '12:00';
    return halves ? ['Morning', 'Afternoon'][index] : `Session ${index + 1}`;
}

/** "Day 2", "Day 2 Morning" in the activity form (elsewhere the server names the days: schedule[i].label). */
export const dayTitle = (day, days) => [`Day ${datesOf(days).indexOf(day.date) + 1}`, sessionName(day, days)].filter(Boolean).join(' ');

/**
 * The day of the schedule to show first (its position): today's time slot that applies now (the latest whose check-in
 * has opened and whose previous one has ended, else today's first), or the first day when none is today.
 */
export function currentDayIndex(days = [], now = new Date()) {
    const today = now.toDateString();
    const indexes = days.map((day, index) => index).filter((index) => new Date(days[index].start_iso).toDateString() === today);
    if (!indexes.length) {
        return -1;
    }
    const opened = indexes.filter((index, position) => {
        const previous = position ? new Date(days[indexes[position - 1]].end_iso) : null;
        return now >= new Date(days[index].opens_iso) && (!previous || now >= previous);
    });
    return opened.length ? opened[opened.length - 1] : indexes[0];
}
