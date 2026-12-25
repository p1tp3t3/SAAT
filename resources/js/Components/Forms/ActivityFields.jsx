import RichTextEditor from '@/Components/Inputs/RichTextEditor';
import { useFormBusy } from '@/Components/Forms/FormBusy';
import ImageField, { imageFieldProps } from '@/Components/Inputs/ImageField';
import TextInput from '@/Components/Inputs/TextInput';
import { DEFAULT_CENTER, GeofencePicker, MAX_RADIUS, MIN_RADIUS } from '@/Components/Others/GeofenceMap';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import FormHelperText from '@mui/material/FormHelperText';
import FormLabel from '@mui/material/FormLabel';
import ToggleButton from '@mui/material/ToggleButton';
import ToggleButtonGroup from '@mui/material/ToggleButtonGroup';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';

/** Field groups shared by the activity wizard (modals, edit page) and the full-page create form. */

/** Side by side on a wide screen, else one under the other. columns: their widths ("5fr 7fr"). */
export const twoColumns = (columns = '1fr 1fr') => ({
    display: 'grid',
    gap: 2.5,
    alignItems: 'start',
    gridTemplateColumns: {
        xs: 'minmax(0, 1fr)',
        lg: columns
            .split(' ')
            .map((width) => `minmax(0, ${width})`)
            .join(' '),
    },
});

const tinted = (color) => (theme) => ({
    p: 2,
    borderRadius: '5px',
    border: 1,
    borderColor: alpha(theme.palette[color].main, 0.25),
    bgcolor: alpha(theme.palette[color].main, theme.palette.mode === 'dark' ? 0.12 : 0.06),
});

/** A schedule's title and description (where it is held is set per day, with PlaceFields). */
export function ActivityDetailsFields({ data, setData, errors = {} }) {
    return (
        <>
            <TextInput
                id="activityScheduleTitle"
                label="Schedule Title"
                required
                placeholder="e.g. Batch 1, First Semester"
                value={data.schedule_title}
                onChange={(event) => setData('schedule_title', event.target.value)}
                error={errors.schedule_title}
            />
            <RichTextEditor
                id="activityDescription"
                label="Description"
                placeholder="What the activity is about, what to bring, reminders…"
                value={data.description ?? ''}
                onChange={(value) => setData('description', value)}
                error={errors.description}
            />
        </>
    );
}

const YEAR_LEVELS = [
    { value: 1, label: '1st Year' },
    { value: 2, label: '2nd Year' },
    { value: 3, label: '3rd Year' },
    { value: 4, label: '4th Year' },
];

/**
 * Rounded pill buttons that toggle on and off (several can be on). options: [{ value, label, title?, disabled? }].
 */
function PillGroup({ options, selected, onToggle, disabled, label }) {
    return (
        <Stack direction="row" useFlexGap spacing={1} sx={{ flexWrap: 'wrap' }} role="group" aria-label={label}>
            {options.map((option) => {
                const on = selected.includes(option.value);
                return (
                    <Button
                        key={option.value}
                        size="small"
                        title={option.title}
                        aria-pressed={on}
                        disabled={disabled || option.disabled}
                        variant={on ? 'contained' : 'outlined'}
                        onClick={() => onToggle(option.value)}
                        sx={{
                            borderRadius: 999,
                            px: 2,
                            minWidth: 0,
                            fontWeight: 500,
                            ...(on ? {} : { color: 'text.primary', borderColor: 'divider', '&:hover': { borderColor: 'primary.main', bgcolor: 'transparent' } }),
                        }}
                    >
                        {option.label}
                    </Button>
                );
            })}
        </Stack>
    );
}

/**
 * Who can attend: all programs or specific ones (one or more), and every year level or specific ones;
 * data: program_scope ('all' | 'specific'), program_ids (strings), year_levels (numbers, empty = every year level),
 * section_ids (strings): for a program divided into sections, some sections of a year level (none = all of its students).
 * A program head opens activities only to the programs they head (`programs` holds just those): no "All programs".
 * taken: the year levels other activities already have on its days ({ [level]: [titles] }, takenYearLevels): they are
 * disabled (and so is "All year levels"), unless chosen already (so they can be taken out).
 */
export function AudienceFields({ data, setData, programs, errors = {}, programError, onChange, taken = {} }) {
    const busy = useFormBusy();
    const { user } = usePage().props.auth;
    const ownProgramsOnly = Boolean(user?.is_program_head && !user?.is_admin && !user?.is_organizer);
    const specific = ownProgramsOnly || data.program_scope === 'specific';
    const programIds = data.program_ids ?? [];
    const yearLevels = data.year_levels ?? [];

    // a program head: always specific programs, and their only program chosen for them
    useEffect(() => {
        if (!ownProgramsOnly) {
            return;
        }
        if (data.program_scope !== 'specific') {
            setData('program_scope', 'specific');
        }
        if (programIds.length === 0 && programs.length === 1) {
            setData('program_ids', [String(programs[0].id)]);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [ownProgramsOnly, data.program_scope, programs.length]);

    const update = (key, value) => {
        setData(key, value);
        onChange?.();
    };

    return (
        <Box>
            {!ownProgramsOnly && (
                <ToggleButtonGroup
                    exclusive
                    size="small"
                    color="primary"
                    value={data.program_scope}
                    onChange={(event, value) => value && update('program_scope', value)}
                    disabled={busy}
                    aria-label="Target programs"
                >
                    <ToggleButton value="all" sx={{ px: 2 }}>
                        All programs
                    </ToggleButton>
                    <ToggleButton value="specific" sx={{ px: 2 }}>
                        Specific programs
                    </ToggleButton>
                </ToggleButtonGroup>
            )}

            {specific && (
                <Stack spacing={2} sx={{ mt: ownProgramsOnly ? 0 : 2 }}>
                    <Box>
                        <FormLabel sx={{ display: 'block', mb: 1, fontSize: '0.875rem' }} error={Boolean(programError || errors.program_ids)}>
                            Programs
                        </FormLabel>
                        <PillGroup
                            label="Programs"
                            options={programs.map((program) => ({ value: String(program.id), label: program.abbreviation, title: program.program_name }))}
                            selected={programIds}
                            onToggle={(value) => update('program_ids', programIds.includes(value) ? programIds.filter((id) => id !== value) : [...programIds, value])}
                            disabled={busy}
                        />
                        {(programError || errors.program_ids) && <FormHelperText error>{programError || errors.program_ids}</FormHelperText>}
                    </Box>
                </Stack>
            )}

            <Box sx={{ mt: 2 }}>
                <FormLabel sx={{ display: 'block', mb: 1, fontSize: '0.875rem' }} error={Boolean(errors.year_levels || errors['year_levels.0'])}>
                    Year levels
                </FormLabel>
                <PillGroup
                    label="Year levels"
                    options={[
                        { value: 'all', label: 'All year levels', disabled: yearLevels.length > 0 && Object.keys(taken).length > 0 },
                        ...YEAR_LEVELS.map((level) => ({
                            ...level,
                            disabled: Boolean(taken[level.value]) && !yearLevels.includes(level.value),
                            title: taken[level.value] ? `Taken by ${taken[level.value].map((title) => `“${title}”`).join(', ')}` : undefined,
                        })),
                    ]}
                    selected={yearLevels.length ? yearLevels : ['all']}
                    onToggle={(value) =>
                        update('year_levels', value === 'all' ? [] : yearLevels.includes(value) ? yearLevels.filter((level) => level !== value) : [...yearLevels, value].sort())
                    }
                    disabled={busy}
                />
                {(errors.year_levels || errors['year_levels.0']) && <FormHelperText error>{errors.year_levels || errors['year_levels.0']}</FormHelperText>}
            </Box>

            <SectionPicker
                data={data}
                programs={specific ? programs.filter((program) => programIds.includes(String(program.id))) : programs}
                onChange={(ids) => update('section_ids', ids)}
                disabled={busy}
            />
        </Box>
    );
}

/**
 * The sections of the chosen programs divided into sections, by year level (the chosen ones, or all): "All" (every
 * student of that year level) or some of its sections. Only shown when such a program is chosen.
 */
function SectionPicker({ data, programs, onChange, disabled }) {
    const levels = data.year_levels?.length ? data.year_levels.map(Number) : YEAR_LEVELS.map((level) => level.value);
    const chosen = (data.section_ids ?? []).map(String);
    const groups = programs
        .filter((program) => program.has_sections)
        .flatMap((program) =>
            levels
                .map((level) => ({
                    key: `${program.id}-${level}`,
                    label: `${program.abbreviation} ${YEAR_LEVELS.find((item) => item.value === level)?.label ?? ''}`,
                    sections: (program.sections ?? []).filter((section) => Number(section.year_level) === level && (!section.archived || chosen.includes(String(section.id)))),
                }))
                .filter((group) => group.sections.length > 0),
        );
    if (!groups.length) {
        return null;
    }

    return (
        <Box sx={{ mt: 2 }}>
            <FormLabel sx={{ display: 'block', mb: 0.5, fontSize: '0.875rem' }}>Sections</FormLabel>
            <Typography variant="caption" sx={{ display: 'block', color: 'text.secondary', mb: 1 }}>
                All, or only some sections of a year level.
            </Typography>
            <Stack spacing={1}>
                {groups.map((group) => {
                    const ids = group.sections.map((section) => String(section.id));
                    const picked = chosen.filter((id) => ids.includes(id));
                    return (
                        <Box key={group.key} sx={{ display: 'flex', alignItems: 'center', gap: 1.5, flexWrap: 'wrap' }}>
                            <Typography variant="body2" sx={{ minWidth: 112, fontWeight: 500 }}>
                                {group.label}
                            </Typography>
                            <PillGroup
                                label={`Sections of ${group.label}`}
                                options={[{ value: 'all', label: 'All' }, ...group.sections.map((section) => ({ value: String(section.id), label: section.name }))]}
                                selected={picked.length ? picked : ['all']}
                                onToggle={(value) => {
                                    const others = chosen.filter((id) => !ids.includes(id));
                                    const next = value === 'all' ? [] : picked.includes(value) ? picked.filter((id) => id !== value) : [...picked, value];
                                    // every section picked is the same as all of them
                                    onChange([...others, ...(next.length === ids.length ? [] : next)]);
                                }}
                                disabled={disabled}
                            />
                        </Box>
                    );
                })}
            </Stack>
        </Box>
    );
}

/** An empty place for a day: at the default location (Settings), with the default radius. */
export function emptyPlace() {
    return {
        location: '',
        latitude: DEFAULT_CENTER.lat.toFixed(7),
        longitude: DEFAULT_CENTER.lng.toFixed(7),
        geofence_radius: 100,
        venue_photo: null,
        venue_photo_url: null,
        remove_venue_photo: false,
        kiosk_ids: [],
    };
}

/**
 * Where a day is held: the venue's name, a photo of it, and the check-in area (map pin and radius). Check-in is
 * always verified against the area, so the pin is always set.
 * place / setPlace: the place's values and a setter like useForm's setData ((key, value) or an updater);
 * errors: the form's errors, read as `${errorPrefix}${field}` (e.g. "schedule.1." for a day's own place);
 * kiosks: the organizer's, to assign here ([{ id, code }]; none assigned: all of them);
 * onSurface(surface) reports land / water for the pin; error: a message to show under the map.
 */
export function PlaceFields({ place, setPlace, kiosks = [], errors = {}, errorPrefix = '', idPrefix = 'activity', onSurface, error, onChange }) {
    const busy = useFormBusy();
    const changed = () => onChange?.();
    const fieldError = (field) => errors[`${errorPrefix}${field}`];
    const kioskIds = place.kiosk_ids ?? [];
    const kioskError = Object.entries(errors).find(([key]) => key.startsWith(`${errorPrefix}kiosk_ids`))?.[1];

    return (
        <Box sx={twoColumns('5fr 7fr')}>
            <Stack spacing={2.5}>
                <TextInput
                    id={`${idPrefix}Location`}
                    label="Venue / Location"
                    value={place.location ?? ''}
                    onChange={(event) => setPlace('location', event.target.value)}
                    error={fieldError('location')}
                />
                <ImageField
                    id={`${idPrefix}VenuePhoto`}
                    label="Venue photo"
                    hint="Shown on the map when students tap the activity's pin, so they can find the place."
                    {...imageFieldProps(place, setPlace, { venue_photo: fieldError('venue_photo') }, 'venue_photo')}
                />
            </Stack>

            <Box sx={tinted('primary')}>
                <Typography sx={{ fontWeight: 600, fontSize: '1rem' }} variant="h6">
                    Check-in Area
                </Typography>
                <Typography variant="body2" sx={{ color: 'text.secondary', mt: 0.5 }}>
                    Students can only check in inside this circle.
                </Typography>

                <Stack spacing={2.5} sx={{ mt: 2 }}>
                    {(fieldError('latitude') || fieldError('longitude')) && <Alert severity="error">{fieldError('latitude') || fieldError('longitude')}</Alert>}
                    <TextInput
                        id={`${idPrefix}GeofenceRadius`}
                        label="Radius (meters, optional)"
                        type="number"
                        placeholder="100"
                        slotProps={{ htmlInput: { min: MIN_RADIUS, max: MAX_RADIUS } }}
                        value={place.geofence_radius ?? ''}
                        onChange={(event) => {
                            setPlace('geofence_radius', event.target.value);
                            changed();
                        }}
                        error={fieldError('geofence_radius')}
                        helperText="Or drag the white handle on the map circle to resize it."
                    />
                    <Box>
                        <FormLabel sx={{ display: 'block', mb: 0.5 }}>Map Picker</FormLabel>
                        <Typography sx={{ color: 'text.secondary' }} variant="caption" component="p">
                            Click the map to set the venue (it must be on land) and drag the marker to adjust it. Starts at {DEFAULT_CENTER.label}; the button in the map corner
                            brings you back there.
                        </Typography>
                        <Box sx={{ mt: 1, transition: 'opacity 0.2s', ...(busy ? { opacity: 0.55, pointerEvents: 'none', filter: 'grayscale(0.4)' } : {}) }}>
                            <GeofencePicker
                                latitude={place.latitude}
                                longitude={place.longitude}
                                radius={place.geofence_radius}
                                followCenter
                                onChange={(latitude, longitude) => {
                                    setPlace((current) => ({ ...current, latitude, longitude }));
                                    changed();
                                }}
                                onRadiusChange={(meters) => {
                                    setPlace('geofence_radius', meters);
                                    changed();
                                }}
                                onSurfaceChange={onSurface}
                            />
                        </Box>
                        {error && (
                            <Alert id={`${idPrefix}GeofenceError`} severity="error" sx={{ mt: 1.5 }}>
                                {error}
                            </Alert>
                        )}
                    </Box>
                    <Box>
                        <FormLabel sx={{ display: 'block', mb: 1 }} error={Boolean(kioskError)}>
                            Kiosks
                        </FormLabel>
                        {kiosks.length ? (
                            <>
                                <PillGroup
                                    label="Kiosks"
                                    options={[{ value: 'all', label: 'All kiosks' }, ...kiosks.map((kiosk) => ({ value: kiosk.id, label: kiosk.code }))]}
                                    selected={kioskIds.length ? kioskIds : ['all']}
                                    onToggle={(value) =>
                                        setPlace('kiosk_ids', value === 'all' ? [] : kioskIds.includes(value) ? kioskIds.filter((id) => id !== value) : [...kioskIds, value])
                                    }
                                    disabled={busy}
                                />
                                <FormHelperText error={Boolean(kioskError)}>{kioskError ?? 'Students can only time in and out at these kiosks.'}</FormHelperText>
                            </>
                        ) : (
                            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                No kiosk yet. Add one in Kiosk Management.
                            </Typography>
                        )}
                    </Box>
                </Stack>
            </Box>
        </Box>
    );
}

/** What is wrong with a place's pin and radius before saving (null when it is fine). surface: from the map picker. */
export function placeProblem(place, surface) {
    const latitude = Number(place.latitude);
    const longitude = Number(place.longitude);
    const radiusEmpty = place.geofence_radius === '' || place.geofence_radius === null || place.geofence_radius === undefined;
    const radius = Number(place.geofence_radius);
    const set = (value) => value !== '' && value !== null && value !== undefined;

    if (!(set(place.latitude) && Number.isFinite(latitude) && Math.abs(latitude) <= 90 && set(place.longitude) && Number.isFinite(longitude) && Math.abs(longitude) <= 180)) {
        return 'Set the venue on the map: click the map or drag the pin.';
    }
    if (surface === 'water') return 'The venue is on water. Move it onto land.';
    if (surface === 'area-water') return 'Most of the check-in area is over water. Make the radius smaller or move the pin onto land.';
    if (surface === 'checking') return 'Still checking the location, try again in a moment.';
    // the radius is optional: left empty, the default (100 m) is used
    if (!radiusEmpty && (!Number.isFinite(radius) || radius < MIN_RADIUS || radius > MAX_RADIUS)) {
        return `The radius must be between ${MIN_RADIUS} and ${MAX_RADIUS} meters.`;
    }
    return null;
}
