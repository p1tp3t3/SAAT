import { confirmCreate, confirmUpdate, useConfirm } from '@/Providers/ConfirmProvider';
import ActivityReview from '@/Components/Forms/ActivityReview';
import FormBusy from '@/Components/Forms/FormBusy';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import { ActivityDetailsFields, AudienceFields, PlaceFields, emptyPlace, placeProblem, twoColumns } from '@/Components/Forms/ActivityFields';
import ImageField, { imageFieldProps } from '@/Components/Inputs/ImageField';
import ScheduleCalendar, {
    audienceClashes,
    takenYearLevels,
    heldDays,
    initialSchedule,
    scheduleDaysPayload,
    scheduleDaysStatus,
    sectionRows,
    shareStudents,
} from '@/Components/Forms/ScheduleCalendar';
import { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import { activityService } from '@/Services/Activity/ActivityService';
import useServiceForm, { submitErrorMessage } from '@/Hooks/useServiceForm';
import { useNotice } from '@/Providers/NoticeProvider';
import { router } from '@inertiajs/react';
import Box from '@mui/material/Box';
import FormControlLabel from '@mui/material/FormControlLabel';
import LinearProgress from '@mui/material/LinearProgress';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Step from '@mui/material/Step';
import StepLabel from '@mui/material/StepLabel';
import Stepper from '@mui/material/Stepper';
import Switch from '@mui/material/Switch';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Typography from '@mui/material/Typography';
import StepCarousel from '@/Components/Others/StepCarousel';
import { useMemo, useState } from 'react';
import { sectionsLabel, targetLabel } from '@/utils/format';
import { LATE_MINUTES, datesOf, dayTitle, eachDay, shortTime, slotOf } from '@/utils/schedule';
import { checkForm, required } from '@/utils/validation';

export { AudienceFields };

const STEPS = ['Schedule Details', 'Schedule & Students', 'Location', 'Review'];

/** The place fields of an activity day from the server (or the activity's current place). */
const placeFrom = (source) => ({
    ...emptyPlace(),
    location: source?.location ?? '',
    ...(source?.latitude !== null && source?.latitude !== undefined ? { latitude: source.latitude, longitude: source.longitude } : {}),
    geofence_radius: source?.geofence_radius ?? 100,
    venue_photo_url: source?.venue_photo_url ?? null,
    kiosk_ids: source?.kiosk_ids ?? [],
});

/** A form error that belongs to the Schedule step (dates and times), not to a day's place. */
const isScheduleError = (key) =>
    key === 'start_date' || key === 'end_date' || key === 'schedule' || /^schedule\.\d+\.(date|session|start_time|end_time|registration_minutes)$/.test(key);

/** A form error about who a day is for (with students per day): set in the Schedule step, on that day's tab. */
const isAudienceError = (key) => /^schedule\.\d+\.(program_scope|program_ids|year_levels|section_ids)(\.|$)/.test(key);

/** Who can attend, from the form's values or a day of the activity from the server. */
const audienceFrom = (source) => ({
    program_scope: source?.program_scope ?? 'all',
    program_ids: (source?.program_ids ?? []).map(String),
    year_levels: source?.year_levels ?? [],
    section_ids: (source?.section_ids ?? []).map(String),
});

/** "Mon, Dec 07" */
const shortDate = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: '2-digit' });

export function initialActivityData(activity, series = null) {
    return {
        series: series?.id ?? null,
        schedule_title: activity?.schedule_title ?? '',
        description: activity?.description ?? '',
        // who can attend: the same students every day (these fields), or each day's own (audiences, by slot: utils/schedule.js)
        ...audienceFrom(activity),
        separate_audiences: Boolean(activity?.separate_audiences),
        audiences: activity?.separate_audiences ? Object.fromEntries(activity.schedule.map((day) => [slotOf(day), audienceFrom(day)])) : {},
        start_date: activity?.start_date ?? '',
        end_date: activity?.end_date ?? '',
        // the days it runs, each with its own times: [{ date, session, start_time, end_time, registration_minutes }]
        schedule: scheduleDaysPayload(initialSchedule(activity)),
        // where it is held: one place for every day (these fields), or a place per day (places, by slot)
        ...placeFrom(activity),
        separate_locations: Boolean(activity?.separate_locations),
        // (a new activity has none yet: each day starts from the place of every day)
        places: activity?.id ? Object.fromEntries(activity.schedule.map((day) => [slotOf(day), placeFrom(day)])) : {},
        // the poster: the saved one (URL), a newly chosen File, and a remove flag
        poster_url: activity?.poster_url ?? null,
        poster: null,
        remove_poster: false,
    };
}

/**
 * What another schedule of an activity starts from: its latest one's description, times of a day, students and place. The
 * dates are new, and so is the poster (it usually shows the date).
 */
const anotherSchedule = (latest, date) => ({
    ...latest,
    id: undefined,
    schedule_title: '',
    separate_audiences: false,
    separate_locations: false,
    start_date: '',
    end_date: '',
    poster_url: null,
    schedule: (latest?.schedule?.length ? latest.schedule.slice(0, 1) : [{ start_time: '', end_time: '' }]).map((day) => ({ ...day, date: date ?? '', session: 1 })),
});

function StepIndicator({ step }) {
    return (
        <Stepper activeStep={step - 1} alternativeLabel>
            {STEPS.map((label) => (
                <Step key={label}>
                    <StepLabel slotProps={{ label: { sx: { fontSize: '0.75rem', fontWeight: 600 } } }}>{label}</StepLabel>
                </Step>
            ))}
        </Stepper>
    );
}

/**
 * What is set per day (students, places; by slot) once the schedule has changed: a new time slot starts from its
 * date's, and a one-day activity moved to another date keeps its own.
 */
function carryOver(values, previous, next) {
    const result = { ...values };
    next.days.forEach((day, index) => {
        const slot = slotOf(day);
        if (!day.date || result[slot]) return;
        const moved = !previous.multi && !next.multi && previous.days.length === next.days.length ? previous.days[index] : null;
        const source = moved ?? previous.days.find((item) => item.date === day.date && values[slotOf(item)]);
        if (source && values[slotOf(source)]) result[slot] = values[slotOf(source)];
    });
    return result;
}

/** A tab per day ("Day 1 / Mon, Dec 07"), or per time slot ("Day 1 Morning"). */
function DayTabs({ days, value, onChange }) {
    return (
        <Tabs
            value={Math.min(value, days.length - 1)}
            onChange={(_, next) => onChange(next)}
            variant="scrollable"
            scrollButtons="auto"
            aria-label="Days"
            sx={{ borderBottom: 1, borderColor: 'divider' }}
        >
            {days.map((day, index) => (
                <Tab
                    key={slotOf(day)}
                    value={index}
                    sx={{ textTransform: 'none', alignItems: 'flex-start', minHeight: 56 }}
                    label={
                        <Box sx={{ textAlign: 'left', maxWidth: 240 }}>
                            <Typography sx={{ fontWeight: 600, fontSize: '0.875rem' }}>{dayTitle(day, days)}</Typography>
                            <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                {shortDate(day.date)}
                                {day.startTime && day.endTime && ` · ${shortTime(day.startTime)} – ${shortTime(day.endTime)}`}
                            </Typography>
                        </Box>
                    }
                />
            ))}
        </Tabs>
    );
}

/**
 * The form of a schedule, one of the times an activity is held, in four steps (Schedule Details -> Schedule & Students ->
 * Location -> Review: everything entered, checked before saving). The activity itself only has a title (SeriesFormModal).
 *
 * activity: the schedule being edited; or for a new one series: the activity it is added to ({ id, title }), latest: its latest
 * schedule, which the form is filled in from (null: none yet), and initialDate: the date it starts on (Y-m-d, picked on the calendar).
 * variant "list": inside a DialogShell; renders the dialog header (`title`), body and footer.
 * variant "edit": the full page form. Status is not set here: each day has its own (automatic, or set on the schedule's page).
 */
export default function ActivityWizard({
    activity = null,
    programs,
    kiosks = [],
    scheduleActivities,
    onCancel,
    cancelHref = null,
    variant = 'list',
    title,
    titleId = 'activityWizardTitle',
    onSaved,
    initialDate = null,
    series = null,
    latest = null,
}) {
    const isEdit = !!activity;
    const seed = activity ?? anotherSchedule(latest, initialDate);
    const form = useServiceForm(initialActivityData(seed, series));
    const { data, setData, errors } = form;
    const scheduleErrorKeys = (list) => Object.keys(list).filter(isScheduleError);
    const placeErrorKeys = (list) =>
        Object.keys(list).filter(
            (key) =>
                !isScheduleError(key) &&
                !isAudienceError(key) &&
                (key.startsWith('schedule.') || key.startsWith('kiosk_ids') || ['location', 'latitude', 'longitude', 'geofence_radius', 'venue_photo'].includes(key)),
        );
    const [step, setStep] = useState(() => (scheduleErrorKeys(errors).length ? 2 : 1));
    const [programError, setProgramError] = useState(false);
    const [forcedStatus, setForcedStatus] = useState(null);
    const [surface, setSurface] = useState('unknown');
    const [geofenceError, setGeofenceError] = useState(null);
    // a place per day: the day whose place is shown
    const [placeTab, setPlaceTab] = useState(0);
    // the open day of the schedule, and with students per day the time slot whose students are being changed
    // (its slot), and whether one still needs a program
    const [openDate, setOpenDate] = useState('');
    const [openSlot, setOpenSlot] = useState(null);
    const [audienceError, setAudienceError] = useState(false);

    // One day or several, each with its own times (kept here so a date picked before the times is not lost);
    // the form sends the days (schedule) and the first start / last end (start_date / end_date).
    const [schedule, setScheduleState] = useState(() => initialSchedule(seed));

    const setSchedule = (next) => {
        setForcedStatus(null);
        setScheduleState(next);
        const days = heldDays(next);
        const first = days[0];
        const last = days[days.length - 1];
        const severalSlots = (list) => datesOf(list).length < list.length;
        // a date just got several time slots: they are for different students (it can be switched off)
        const split = severalSlots(days) && !severalSlots(heldDays(schedule));
        setData((current) => ({
            ...current,
            ...(split ? { separate_audiences: true } : {}),
            audiences: carryOver(current.audiences, schedule, next),
            places: carryOver(current.places, schedule, next),
            schedule: scheduleDaysPayload(next),
            start_date: first?.startTime ? `${first.date}T${first.startTime}` : '',
            end_date: last?.endTime ? `${last.date}T${last.endTime}` : '',
            // back to one day with one time: the students set for it are the activity's
            ...(current.separate_audiences && !next.multi && next.days.length < 2
                ? { ...(current.audiences[slotOf(next.days[0] ?? {})] ?? audienceFrom(current)), separate_audiences: false }
                : {}),
        }));
    };

    // who the activity is for, or with students per day who each day is for: a day already taken for them
    // cannot be used (first come, first served)
    const clashAudience = ({ program_scope: scope, program_ids: ids, year_levels: levels, section_ids: sectionIds }) => ({
        programIds: scope === 'specific' ? ids.map(Number) : programs.map((program) => Number(program.id)),
        yearLevels: (levels ?? []).map(Number),
        sections: sectionRows(programs, sectionIds),
    });
    const audience = useMemo(
        () => clashAudience(data),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [data.program_scope, data.program_ids, data.year_levels, data.section_ids, programs],
    );
    const separateAudiences = Boolean(data.separate_audiences);
    const audienceOf = (slot) => data.audiences[slot] ?? audienceFrom(data);
    const setAudienceOf = (slot) => (key, value) =>
        setData((current) => ({ ...current, audiences: { ...current.audiences, [slot]: { ...(current.audiences[slot] ?? audienceFrom(current)), [key]: value } } }));
    // the other activities' days (editing from the list: not this activity's own)
    const otherDays = useMemo(() => (scheduleActivities ?? []).filter((entry) => !activity || String(entry.id) !== String(activity.id)), [scheduleActivities, activity]);
    const datedDays = heldDays(schedule);
    // by slot
    const dayClashes = Object.fromEntries(
        datedDays
            .map((day) => [slotOf(day), audienceClashes(otherDays, [day.date], separateAudiences ? clashAudience(audienceOf(slotOf(day))) : audience)[day.date]])
            .filter(([, clash]) => clash),
    );
    // the year levels already taken on its days, for its programs: disabled in Students
    const takenFor = (dates, who) => takenYearLevels(otherDays, dates, clashAudience(who).programIds);
    const clashTexts = [
        ...new Set(
            datedDays
                .filter((day) => dayClashes[slotOf(day)])
                .map((day) => `${new Date(`${day.date}T00:00:00`).toLocaleDateString(undefined, { month: 'short', day: '2-digit' })}: ${dayClashes[slotOf(day)].text}.`),
        ),
    ];
    const clashStatus = clashTexts.length ? { tone: 'error', text: clashTexts.join(' ') } : null;
    // two time slots of a date at the same time are for different students (the server's ActivityRequest::checkSessions)
    const slotsShareStudents = (one, two) => {
        const [a, b] = [one, two].map((day) => (separateAudiences ? clashAudience(audienceOf(slotOf(day))) : audience));
        return shareStudents(a, b);
    };
    const overlapping = datedDays.find((day, index) =>
        datedDays
            .slice(index + 1)
            .some(
                (other) =>
                    other.date === day.date && day.startTime && other.startTime && day.startTime < other.endTime && other.startTime < day.endTime && slotsShareStudents(day, other),
            ),
    );
    const overlapStatus = overlapping
        ? { tone: 'error', text: `${shortDate(overlapping.date)}: two times for the same students overlap. Change the times or the students.` }
        : null;
    const daysStatus = scheduleDaysStatus(schedule);
    const liveStatus = clashStatus ?? (daysStatus?.tone === 'error' ? daysStatus : (overlapStatus ?? daysStatus));

    // where it is held: a place per day (time slot) only when there are several
    const separate = data.separate_locations && datedDays.length > 1;
    const placeOf = (slot) => data.places[slot] ?? { ...placeFrom(data), venue_photo: data.venue_photo, venue_photo_url: null };
    const setPlaceOf = (slot) => (key, value) =>
        setData((current) => {
            const place = current.places[slot] ?? { ...placeFrom(current), venue_photo: current.venue_photo, venue_photo_url: null };
            const next = typeof key === 'function' ? key(place) : { ...place, [key]: value };
            return { ...current, places: { ...current.places, [slot]: next } };
        });
    const toggleSeparate = (event) => {
        const on = event.target.checked;
        setGeofenceError(null);
        setPlaceTab(0);
        setData((current) => ({
            ...current,
            separate_locations: on,
            // each day starts from the place of every day
            places: on
                ? Object.fromEntries(
                      datedDays.map((day) => [slotOf(day), current.places[slotOf(day)] ?? { ...placeFrom(current), venue_photo: current.venue_photo, venue_photo_url: null }]),
                  )
                : current.places,
        }));
    };

    /** The day's "who can attend", in words. */
    const describeAudience = (day) => {
        const value = audienceOf(slotOf(day));
        return targetLabel({
            ...value,
            programs: programs.filter((program) => value.program_ids.includes(String(program.id))),
            sections_label: sectionsLabel(programs, value.section_ids),
        });
    };
    const needsProgram = (day) => {
        const value = audienceOf(slotOf(day));
        return value.program_scope === 'specific' && value.program_ids.length === 0;
    };
    /** What the server said about the students of the day at this position, by field. */
    const audienceErrorsOf = (index) =>
        Object.fromEntries(
            Object.entries(errors)
                .filter(([key]) => isAudienceError(key) && key.startsWith(`schedule.${index}.`))
                .map(([key, message]) => [key.split('.')[2] === 'year_levels' ? 'year_levels' : 'program_ids', message]),
        );
    const clearAudienceErrors = () => {
        setAudienceError(false);
        setForcedStatus(null);
        const keys = Object.keys(errors).filter((key) => isAudienceError(key) || key === 'schedule');
        if (keys.length) form.clearErrors(...keys);
    };
    const toggleAudiences = (event) => {
        clearAudienceErrors();
        setOpenSlot(null);
        // each day starts from the students of every day
        setData('separate_audiences', event.target.checked);
    };
    /** Every day gets this day's times, students and number of time slots. */
    const copyDay = (date) => {
        clearAudienceErrors();
        const slots = datedDays.filter((day) => day.date === date);
        const days = datesOf(datedDays).flatMap((each) => slots.map((slot) => ({ ...slot, date: each })));
        setSchedule({ ...schedule, days });
        setData((current) => ({
            ...current,
            audiences: {
                ...current.audiences,
                ...Object.fromEntries(days.map((day) => [slotOf(day), audienceFrom(current.audiences[slotOf({ ...day, date })] ?? current)])),
            },
        }));
        notify(`Day ${datesOf(datedDays).indexOf(date) + 1} was copied to all days.`, 'success');
    };
    /** Opens a time slot's students (the day it is on, and its fields). */
    const showStudents = (day) => {
        if (!day) return;
        setOpenDate(day.date);
        setOpenSlot(slotOf(day));
        setTimeout(() => document.querySelector(`[data-day="${day.date}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 350);
    };

    const validateStep = () => {
        if (step === 1) {
            if (!checkForm(form, { schedule_title: required('schedule title') })) {
                document.getElementById('activityScheduleTitle')?.focus();
                return false;
            }
            return true;
        }

        if (step === 2) {
            const days = heldDays(schedule);
            const untimed = days.find((day) => !day.startTime || !day.endTime);
            if (!days.length || untimed) {
                if (untimed) setOpenDate(untimed.date);
                setForcedStatus({
                    tone: 'error',
                    text: schedule.multi ? 'Choose the first and last day, and set the start and end time of every day.' : 'Select a date, start time, and end time.',
                });
                return false;
            }
            if (!separateAudiences && data.program_scope === 'specific' && data.program_ids.length === 0) {
                setProgramError(true);
                document.getElementById('activityStudents')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                return false;
            }
            const unset = separateAudiences ? datedDays.findIndex(needsProgram) : -1;
            if (unset !== -1) {
                setAudienceError(true);
                showStudents(datedDays[unset]);
                return false;
            }
            if (liveStatus?.tone !== 'ok') {
                // a part still missing is said only now, when the user tries to go on
                setForcedStatus({ tone: 'error', text: liveStatus?.text ?? 'Select a date, start time, and end time.' });
                document.getElementById('activityScheduleStatus')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                return false;
            }
            return true;
        }

        // Review: the steps before it were checked on the way here
        if (step === 4) {
            return true;
        }

        // every day's place needs its pin (check-in is always verified against it)
        if (separate) {
            const index = datedDays.findIndex((day, position) => placeProblem(placeOf(slotOf(day)), position === placeTab ? surface : 'land'));
            if (index !== -1) {
                setPlaceTab(index);
                setGeofenceError(placeProblem(placeOf(slotOf(datedDays[index])), index === placeTab ? surface : 'land'));
                return false;
            }
        } else {
            const problem = placeProblem(data, surface);
            if (problem) {
                setGeofenceError(problem);
                return false;
            }
        }

        setGeofenceError(null);
        return true;
    };

    /** Saves through ActivityService; the page then reloads its data (or opens the activity, from the edit page). */
    const submit = () =>
        form.submit(() => (isEdit ? activityService.update(activity.id, form.data) : activityService.create(form.data)), {
            onSuccess: () => {
                if (variant === 'edit') {
                    // edited: its page; new (the New Schedule page): its activity's page
                    router.visit(isEdit ? route('activities.show', activity.id) : route('activities.series.show', series.id));
                    return;
                }
                onSaved?.();
                router.reload({ preserveScroll: true });
            },
            // Field errors show under each field: jump to the step that has them and say so.
            onError: (formErrors, failure) => {
                notify(submitErrorMessage(formErrors, failure), 'error');
                const audienceKey = Object.keys(formErrors).find(isAudienceError);
                if (scheduleErrorKeys(formErrors).length || audienceKey || formErrors.program_ids || formErrors.year_levels) {
                    setStep(2);
                    if (audienceKey) showStudents(datedDays[Number(audienceKey.split('.')[1])]);
                } else if (placeErrorKeys(formErrors).length) {
                    setStep(3);
                    const day = placeErrorKeys(formErrors)
                        .map((key) => key.match(/^schedule\.(\d+)\./)?.[1])
                        .find(Boolean);
                    if (day !== undefined) setPlaceTab(Number(day));
                } else if (formErrors.schedule_title || formErrors.description || formErrors.poster) {
                    setStep(1);
                }
            },
        });

    const confirm = useConfirm();
    const notify = useNotice();

    const next = async () => {
        if (!validateStep()) {
            return;
        }

        if (step < STEPS.length) {
            setStep(step + 1);
            return;
        }

        if (await confirm(isEdit ? confirmUpdate('schedule', data.schedule_title) : confirmCreate('schedule', data.schedule_title))) {
            submit();
        }
    };

    const steps = (
        <StepCarousel active={step - 1}>
            <Box sx={twoColumns('7fr 5fr')}>
                <Stack spacing={2.5}>
                    <ActivityDetailsFields data={data} setData={setData} errors={errors} />
                </Stack>
                <ImageField
                    id="activityPoster"
                    label="Poster"
                    hint="Portrait or landscape. Shown to students on the activity page and on their dashboard's upcoming activity."
                    orientations={{ portrait: '3 / 4', landscape: '4 / 3' }}
                    {...imageFieldProps(data, setData, errors, 'poster')}
                />
            </Box>

            <Stack spacing={2.5}>
                <ScheduleCalendar
                    value={schedule}
                    onChange={setSchedule}
                    scheduleActivities={otherDays}
                    audience={separateAudiences ? null : audience}
                    status={forcedStatus ?? liveStatus}
                    errors={[...new Set(scheduleErrorKeys(errors).map((key) => errors[key]))].filter(Boolean)}
                    openDate={openDate}
                    onOpenDate={setOpenDate}
                    onCopy={copyDay}
                    options={
                        <Box id="activityStudents" sx={{ border: 1, borderColor: 'divider', borderRadius: '5px', p: 2 }}>
                            <Typography sx={{ fontWeight: 600, fontSize: '0.95rem' }}>Students</Typography>
                            {(schedule.multi || datedDays.length > 1) && (
                                <FormControlLabel control={<Switch checked={separateAudiences} onChange={toggleAudiences} />} label={`Different students ${eachDay(datedDays)}`} />
                            )}
                            {separateAudiences ? (
                                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                    {datedDays.length ? 'Press Change under a time to set who can attend it.' : 'Pick the days, then set who can attend each one.'}
                                </Typography>
                            ) : (
                                <Box sx={{ mt: 1 }}>
                                    <AudienceFields
                                        data={data}
                                        setData={setData}
                                        programs={programs}
                                        errors={errors}
                                        programError={programError ? 'Choose at least one program.' : null}
                                        taken={takenFor(
                                            datedDays.map((day) => day.date),
                                            data,
                                        )}
                                        onChange={() => {
                                            setProgramError(false);
                                            clearAudienceErrors();
                                        }}
                                    />
                                </Box>
                            )}
                        </Box>
                    }
                    students={
                        separateAudiences && datedDays.length > 0
                            ? {
                                  openSlot,
                                  onOpenSlot: setOpenSlot,
                                  describe: describeAudience,
                                  problem: (day) =>
                                      dayClashes[slotOf(day)]?.text ??
                                      Object.values(audienceErrorsOf(datedDays.indexOf(day)))[0] ??
                                      (audienceError && needsProgram(day) ? 'Choose at least one program.' : null),
                                  render: (day) => (
                                      <AudienceFields
                                          data={audienceOf(slotOf(day))}
                                          setData={setAudienceOf(slotOf(day))}
                                          programs={programs}
                                          errors={audienceErrorsOf(datedDays.indexOf(day))}
                                          programError={audienceError && needsProgram(day) ? 'Choose at least one program.' : null}
                                          taken={takenFor([day.date], audienceOf(slotOf(day)))}
                                          onChange={clearAudienceErrors}
                                      />
                                  ),
                              }
                            : null
                    }
                >
                    <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                        Students who time in from the start up to {LATE_MINUTES} minutes after it are marked late. After that, Time In closes and they are absent.
                    </Typography>
                </ScheduleCalendar>
            </Stack>

            <Stack spacing={2.5}>
                {datedDays.length > 1 && (
                    <Box sx={{ border: 1, borderColor: 'divider', borderRadius: '5px', px: 2, py: 1.5 }}>
                        <FormControlLabel
                            control={<Switch checked={Boolean(data.separate_locations)} onChange={toggleSeparate} />}
                            label={`Different location or kiosks ${eachDay(datedDays)}`}
                            slotProps={{ typography: { sx: { fontWeight: 600 } } }}
                        />
                        <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                            {separate
                                ? `Set the venue, photo, check-in area and kiosks of ${eachDay(datedDays)}.`
                                : `All ${datedDays.length} ${eachDay(datedDays) === 'each day' ? 'days' : 'time slots'} are held at the same place. Turn this on to set a place for ${eachDay(datedDays)}.`}
                        </Typography>
                    </Box>
                )}

                {separate ? (
                    <>
                        <DayTabs
                            days={datedDays}
                            value={placeTab}
                            onChange={(value) => {
                                setPlaceTab(value);
                                setGeofenceError(null);
                            }}
                        />
                        {datedDays.map((day, index) =>
                            index === Math.min(placeTab, datedDays.length - 1) ? (
                                <PlaceFields
                                    key={slotOf(day)}
                                    idPrefix={`activityDay${index}`}
                                    place={placeOf(slotOf(day))}
                                    kiosks={kiosks}
                                    setPlace={setPlaceOf(slotOf(day))}
                                    errors={errors}
                                    errorPrefix={`schedule.${index}.`}
                                    onSurface={setSurface}
                                    error={geofenceError}
                                    onChange={() => setGeofenceError(null)}
                                />
                            ) : null,
                        )}
                    </>
                ) : (
                    <PlaceFields
                        place={data}
                        setPlace={setData}
                        kiosks={kiosks}
                        errors={errors}
                        onSurface={setSurface}
                        error={geofenceError}
                        onChange={() => setGeofenceError(null)}
                    />
                )}
            </Stack>

            {/* only while it is shown: it has its own map(s) */}
            {step === STEPS.length ? (
                <ActivityReview data={data} days={datedDays} kiosks={kiosks} describeAudience={describeAudience} placeOf={separate ? placeOf : null} onEdit={setStep} />
            ) : (
                <Box />
            )}
        </StepCarousel>
    );

    const body = <Box sx={{ display: 'flex', flexDirection: 'column', height: '100%', minHeight: 0 }}>{steps}</Box>;

    const buttons = (
        <>
            {/* the dialog closes with its X; the full-page edit form has no X, so it keeps Cancel */}
            {variant === 'edit' && cancelHref && (
                <SecondaryButton href={cancelHref} disabled={form.processing}>
                    Cancel
                </SecondaryButton>
            )}
            {step > 1 && (
                <SecondaryButton onClick={() => setStep(step - 1)} disabled={form.processing}>
                    Back
                </SecondaryButton>
            )}
            <PrimaryButton type="submit" loading={form.processing} loadingText="Saving...">
                {step === STEPS.length ? (isEdit ? 'Save Changes' : 'Save Schedule') : 'Next'}
            </PrimaryButton>
        </>
    );

    const onSubmit = (event) => {
        event.preventDefault();
        next();
    };

    if (variant === 'list') {
        return (
            <>
                <ModalHeader id={titleId} title={title} onClose={form.processing ? undefined : onCancel}>
                    <StepIndicator step={step} />
                </ModalHeader>
                <ModalForm noValidate onSubmit={onSubmit} busy={form.processing}>
                    {/* No padding / scrolling here: each carousel step scrolls on its own. */}
                    <ModalBody sx={{ p: 0, py: 0, overflow: 'hidden', display: 'flex', flexDirection: 'column' }}>{body}</ModalBody>
                    <ModalFooter>{buttons}</ModalFooter>
                </ModalForm>
            </>
        );
    }

    return (
        <Paper
            component="form"
            noValidate
            onSubmit={onSubmit}
            aria-busy={form.processing || undefined}
            sx={{ position: 'relative', overflow: 'hidden', boxShadow: 3 }}
        >
            {form.processing && <LinearProgress sx={{ position: 'absolute', insetInline: 0, top: 0, height: 3 }} />}
            <Box sx={{ px: 3, py: 2.5, borderBottom: 1, borderColor: 'divider' }}>
                <StepIndicator step={step} />
            </Box>
            {/* Fixed height: the steps slide inside it instead of resizing the card; the whole card (with its buttons) fits the
                window under the page's bars and title */}
            <Box sx={{ height: { xs: 560, md: 'max(420px, calc(100vh - 420px))' } }}>
                <FormBusy busy={form.processing}>{body}</FormBusy>
            </Box>
            <Box sx={{ display: 'flex', justifyContent: 'flex-end', gap: 1, px: 3, py: 2, borderTop: 1, borderColor: 'divider', bgcolor: 'action.hover' }}>{buttons}</Box>
        </Paper>
    );
}
