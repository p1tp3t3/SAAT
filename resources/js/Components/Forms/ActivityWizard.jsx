import { confirmCreate, confirmUpdate, useConfirm } from '@/Components/Modals/ConfirmProvider';
import FormBusy from '@/Components/Forms/FormBusy';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import { ActivityDetailsFields, AudienceFields, PlaceFields, emptyPlace, placeProblem } from '@/Components/Forms/ActivityFields';
import ImageField, { imageFieldProps } from '@/Components/Inputs/ImageField';
import ScheduleCalendar, { audienceClashes, heldDays, initialSchedule, scheduleDaysPayload, scheduleDaysStatus } from '@/Components/Forms/ScheduleCalendar';
import { ModalBody, ModalFooter, ModalForm, ModalHeader } from '@/Components/Modals/DialogShell';
import { activityService } from '@/Services/Activity/ActivityService';
import useServiceForm, { submitErrorMessage } from '@/Hooks/useServiceForm';
import { useNotice } from '@/Components/Others/NoticeProvider';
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
import { checkForm, required } from '@/utils/validation';

export { AudienceFields };

const STEPS = ['Activity Details', 'Schedule', 'Location'];

/** The place fields of an activity day from the server (or the activity's current place). */
const placeFrom = (source) => ({
    ...emptyPlace(),
    location: source?.location ?? '',
    ...(source?.latitude !== null && source?.latitude !== undefined ? { latitude: source.latitude, longitude: source.longitude } : {}),
    geofence_radius: source?.geofence_radius ?? 100,
    venue_photo_url: source?.venue_photo_url ?? null,
});

/** A form error that belongs to the Schedule step (dates and times), not to a day's place. */
const isScheduleError = (key) => key === 'start_date' || key === 'end_date' || key === 'schedule' || /^schedule\.\d+\.(date|start_time|end_time)$/.test(key);

/** "Mon, Dec 07" */
const shortDate = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: '2-digit' });

export function initialActivityData(activity) {
    return {
        title: activity?.title ?? '',
        description: activity?.description ?? '',
        program_scope: activity?.program_scope ?? 'all',
        program_ids: (activity?.program_ids ?? []).map(String),
        year_levels: activity?.year_levels ?? [],
        start_date: activity?.start_date ?? '',
        end_date: activity?.end_date ?? '',
        // the days it runs, each with its own times: [{ date, start_time, end_time }]
        schedule: scheduleDaysPayload(initialSchedule(activity)),
        // where it is held: one place for every day (these fields), or a place per day (places, by date)
        ...placeFrom(activity),
        separate_locations: Boolean(activity?.separate_locations),
        places: Object.fromEntries((activity?.schedule ?? []).map((day) => [day.date, placeFrom(day)])),
        // the poster: the saved one (URL), a newly chosen File, and a remove flag
        poster_url: activity?.poster_url ?? null,
        poster: null,
        remove_poster: false,
    };
}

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
 * Three-step activity form (Activity Details -> Schedule -> Location).
 *
 * variant "list": inside a DialogShell (create/edit modals); renders the dialog header (`title`), body and footer.
 * variant "edit": the full page form (editing, or creating: then it opens the list once saved). Status is not set here:
 * each day has its own (automatic, or set on the activity page).
 * initialDate: a new activity starts on this date (Y-m-d, e.g. a date clicked on the activity calendar).
 */
export default function ActivityWizard({
    activity = null,
    programs,
    scheduleActivities,
    onCancel,
    cancelHref = null,
    variant = 'list',
    title,
    titleId = 'activityWizardTitle',
    onSaved,
    initialDate = null,
}) {
    const isEdit = !!activity;
    // what the form starts from: the activity, or for a new one the date it was started on (if any)
    const seed = activity ?? (initialDate ? { schedule: [{ date: initialDate, start_time: '', end_time: '' }] } : null);
    const form = useServiceForm(initialActivityData(seed));
    const { data, setData, errors } = form;
    const scheduleErrorKeys = (list) => Object.keys(list).filter(isScheduleError);
    const placeErrorKeys = (list) =>
        Object.keys(list).filter(
            (key) => !isScheduleError(key) && (key.startsWith('schedule.') || ['location', 'latitude', 'longitude', 'geofence_radius', 'venue_photo'].includes(key)),
        );
    const [step, setStep] = useState(() => (scheduleErrorKeys(errors).length ? 2 : 1));
    const [programError, setProgramError] = useState(false);
    const [forcedStatus, setForcedStatus] = useState(null);
    const [surface, setSurface] = useState('unknown');
    const [geofenceError, setGeofenceError] = useState(null);
    // a place per day: the day whose place is shown
    const [placeTab, setPlaceTab] = useState(0);

    // One day or several, each with its own times (kept here so a date picked before the times is not lost);
    // the form sends the days (schedule) and the first start / last end (start_date / end_date).
    const [schedule, setScheduleState] = useState(() => initialSchedule(seed));

    const setSchedule = (next) => {
        setForcedStatus(null);
        setScheduleState(next);
        const days = heldDays(next);
        const first = days[0];
        const last = days[days.length - 1];
        setData((current) => ({
            ...current,
            schedule: scheduleDaysPayload(next),
            start_date: first?.startTime ? `${first.date}T${first.startTime}` : '',
            end_date: last?.endTime ? `${last.date}T${last.endTime}` : '',
        }));
    };

    // who the activity is for (step 1): a day already taken for them cannot be used (first come, first served)
    const audience = useMemo(
        () => ({
            programIds: data.program_scope === 'specific' ? data.program_ids.map(Number) : programs.map((program) => Number(program.id)),
            yearLevels: (data.year_levels ?? []).map(Number),
        }),
        [data.program_scope, data.program_ids, data.year_levels, programs],
    );
    // the other activities' days (editing from the list: not this activity's own)
    const otherDays = useMemo(() => (scheduleActivities ?? []).filter((entry) => !activity || String(entry.id) !== String(activity.id)), [scheduleActivities, activity]);
    const dayClashes = audienceClashes(
        otherDays,
        heldDays(schedule).map((day) => day.date),
        audience,
    );
    const clashDates = Object.keys(dayClashes).sort();
    const clashStatus = clashDates.length
        ? {
              tone: 'error',
              text: clashDates
                  .map((date) => `${new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { month: 'short', day: '2-digit' })}: ${dayClashes[date].text}.`)
                  .join(' '),
          }
        : null;
    const liveStatus = clashStatus ?? scheduleDaysStatus(schedule);

    // where it is held: a place per day only for an activity of several days
    const datedDays = heldDays(schedule);
    const separate = data.separate_locations && datedDays.length > 1;
    const placeOf = (date) => data.places[date] ?? { ...placeFrom(data), venue_photo: data.venue_photo, venue_photo_url: null };
    const setPlaceOf = (date) => (key, value) =>
        setData((current) => {
            const place = current.places[date] ?? { ...placeFrom(current), venue_photo: current.venue_photo, venue_photo_url: null };
            const next = typeof key === 'function' ? key(place) : { ...place, [key]: value };
            return { ...current, places: { ...current.places, [date]: next } };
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
                      datedDays.map((day) => [day.date, current.places[day.date] ?? { ...placeFrom(current), venue_photo: current.venue_photo, venue_photo_url: null }]),
                  )
                : current.places,
        }));
    };

    const validateStep = () => {
        if (step === 1) {
            if (!checkForm(form, { title: required('activity title') })) {
                document.getElementById('activityTitle')?.focus();
                return false;
            }
            if (data.program_scope === 'specific' && data.program_ids.length === 0) {
                setProgramError(true);
                return false;
            }
            return true;
        }

        if (step === 2) {
            const days = heldDays(schedule);
            if (!days.length || days.some((day) => !day.startTime || !day.endTime)) {
                setForcedStatus({
                    tone: 'error',
                    text: schedule.multi ? 'Choose the first and last day, and set the start and end time of every day.' : 'Select a date, start time, and end time.',
                });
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

        // every day's place needs its pin (check-in is always verified against it)
        if (separate) {
            const index = datedDays.findIndex((day, position) => placeProblem(placeOf(day.date), position === placeTab ? surface : 'land'));
            if (index !== -1) {
                setPlaceTab(index);
                setGeofenceError(placeProblem(placeOf(datedDays[index].date), index === placeTab ? surface : 'land'));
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
                    router.visit(isEdit ? route('admin.activities.show', activity.id) : route('admin.activities.index'));
                    return;
                }
                onSaved?.();
                router.reload({ preserveScroll: true });
            },
            // Field errors show under each field: jump to the step that has them and say so.
            onError: (formErrors, failure) => {
                notify(submitErrorMessage(formErrors, failure), 'error');
                if (scheduleErrorKeys(formErrors).length) {
                    setStep(2);
                } else if (placeErrorKeys(formErrors).length) {
                    setStep(3);
                    const day = placeErrorKeys(formErrors)
                        .map((key) => key.match(/^schedule\.(\d+)\./)?.[1])
                        .find(Boolean);
                    if (day !== undefined) setPlaceTab(Number(day));
                } else if (formErrors.title || formErrors.program_ids || formErrors.year_levels || formErrors.poster) {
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

        if (step < 3) {
            setStep(step + 1);
            return;
        }

        if (await confirm(isEdit ? confirmUpdate('activity', data.title) : confirmCreate('activity', data.title))) {
            submit();
        }
    };

    const steps = (
        <StepCarousel active={step - 1}>
            <Stack spacing={2.5}>
                <ActivityDetailsFields data={data} setData={setData} errors={errors} />
                <ImageField
                    id="activityPoster"
                    label="Poster"
                    hint="Portrait or landscape. Shown to students on the activity page and on their dashboard's upcoming activity."
                    orientations={{ portrait: '3 / 4', landscape: '4 / 3' }}
                    {...imageFieldProps(data, setData, errors, 'poster')}
                />
                <AudienceFields
                    data={data}
                    setData={setData}
                    programs={programs}
                    errors={errors}
                    programError={programError ? 'Choose at least one program.' : null}
                    onChange={() => setProgramError(false)}
                />
            </Stack>

            <Stack spacing={2.5}>
                <ScheduleCalendar
                    value={schedule}
                    onChange={setSchedule}
                    scheduleActivities={otherDays}
                    audience={audience}
                    status={forcedStatus ?? liveStatus}
                    errors={[...new Set(scheduleErrorKeys(errors).map((key) => errors[key]))].filter(Boolean)}
                />
            </Stack>

            <Stack spacing={2.5}>
                {datedDays.length > 1 && (
                    <Box sx={{ border: 1, borderColor: 'divider', borderRadius: '5px', px: 2, py: 1.5 }}>
                        <FormControlLabel
                            control={<Switch checked={Boolean(data.separate_locations)} onChange={toggleSeparate} />}
                            label="Different location each day"
                            slotProps={{ typography: { sx: { fontWeight: 600 } } }}
                        />
                        <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                            {separate
                                ? 'Set the venue, photo and check-in area of each day.'
                                : `All ${datedDays.length} days are held at the same place. Turn this on to set a place for each day.`}
                        </Typography>
                    </Box>
                )}

                {separate ? (
                    <>
                        <Tabs
                            value={Math.min(placeTab, datedDays.length - 1)}
                            onChange={(_, value) => {
                                setPlaceTab(value);
                                setGeofenceError(null);
                            }}
                            variant="scrollable"
                            scrollButtons="auto"
                            aria-label="Days"
                            sx={{ borderBottom: 1, borderColor: 'divider' }}
                        >
                            {datedDays.map((day, index) => (
                                <Tab
                                    key={day.date}
                                    value={index}
                                    sx={{ textTransform: 'none', alignItems: 'flex-start', minHeight: 56 }}
                                    label={
                                        <Box sx={{ textAlign: 'left' }}>
                                            <Typography sx={{ fontWeight: 600, fontSize: '0.875rem' }}>Day {index + 1}</Typography>
                                            <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                                                {shortDate(day.date)}
                                            </Typography>
                                        </Box>
                                    }
                                />
                            ))}
                        </Tabs>
                        {datedDays.map((day, index) =>
                            index === Math.min(placeTab, datedDays.length - 1) ? (
                                <PlaceFields
                                    key={day.date}
                                    idPrefix={`activityDay${index}`}
                                    place={placeOf(day.date)}
                                    setPlace={setPlaceOf(day.date)}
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
                    <PlaceFields place={data} setPlace={setData} errors={errors} onSurface={setSurface} error={geofenceError} onChange={() => setGeofenceError(null)} />
                )}
            </Stack>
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
                {step === 3 ? (isEdit ? 'Save Changes' : 'Save Activity') : 'Next'}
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
            sx={{ position: 'relative', maxWidth: 768, overflow: 'hidden', boxShadow: 3 }}
        >
            {form.processing && <LinearProgress sx={{ position: 'absolute', insetInline: 0, top: 0, height: 3 }} />}
            <Box sx={{ px: 3, py: 2.5, borderBottom: 1, borderColor: 'divider' }}>
                <StepIndicator step={step} />
            </Box>
            {/* Fixed height: the steps slide inside it instead of resizing the card. */}
            <Box sx={{ height: { xs: 560, md: 620 } }}>
                <FormBusy busy={form.processing}>{body}</FormBusy>
            </Box>
            <Box sx={{ display: 'flex', justifyContent: 'flex-end', gap: 1, px: 3, py: 2, borderTop: 1, borderColor: 'divider', bgcolor: 'action.hover' }}>{buttons}</Box>
        </Paper>
    );
}
