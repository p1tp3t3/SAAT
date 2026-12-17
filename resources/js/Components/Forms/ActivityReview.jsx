import { twoColumns } from '@/Components/Forms/ActivityFields';
import { useFormBusy } from '@/Components/Forms/FormBusy';
import { GeofencePreview } from '@/Components/Others/GeofenceMap';
import Icon from '@/Components/Others/Icon';
import RichText from '@/Components/Others/RichText';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';
import { LATE_MINUTES, datesOf, dayTitle, sessionName, shortTime, slotOf } from '@/utils/schedule';

/** More days than this: the rest are behind "Show all". */
const LISTED = 10;

const DEFAULT_RADIUS = 100;

const longDate = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });

/** A step of the wizard, with a button back to it. */
function Section({ title, onEdit, children }) {
    const busy = useFormBusy();

    return (
        <Box component="section" aria-label={title} sx={{ border: 1, borderColor: 'divider', borderRadius: '5px', overflow: 'hidden' }}>
            <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', px: 2, py: 1, bgcolor: 'action.hover', borderBottom: 1, borderColor: 'divider' }}>
                <Typography component="h3" sx={{ fontWeight: 600, fontSize: '0.95rem' }}>
                    {title}
                </Typography>
                <Button size="small" disabled={busy} onClick={onEdit} aria-label={`Edit ${title}`} startIcon={<Icon name="pencil" className="h-4 w-4" />}>
                    Edit
                </Button>
            </Box>
            <Stack spacing={2} sx={{ p: 2 }}>
                {children}
            </Stack>
        </Box>
    );
}

/** A label and its value ("None" when it was left empty). */
function Item({ label, empty = 'None', children }) {
    return (
        <Box sx={{ minWidth: 0 }}>
            <Typography variant="caption" component="p" sx={{ color: 'text.secondary' }}>
                {label}
            </Typography>
            {children ? (
                <Box sx={{ fontSize: '0.95rem', overflowWrap: 'anywhere' }}>{children}</Box>
            ) : (
                <Typography variant="body2" sx={{ color: 'text.secondary', fontStyle: 'italic' }}>
                    {empty}
                </Typography>
            )}
        </Box>
    );
}

/** The image that will be saved: the newly chosen file, or the saved one unless it is being removed (null: none). */
function Picture({ source, field, alt }) {
    const file = source[field] ?? null;
    const saved = source[`remove_${field}`] ? null : (source[`${field}_url`] ?? null);
    const [chosen, setChosen] = useState(null);

    useEffect(() => {
        if (!file) {
            setChosen(null);
            return undefined;
        }
        const url = URL.createObjectURL(file);
        setChosen(url);
        return () => URL.revokeObjectURL(url);
    }, [file]);

    const url = file ? chosen : saved;

    return (
        url && (
            <Box component="img" src={url} alt={alt} sx={{ display: 'block', mt: 0.5, maxWidth: '100%', maxHeight: 220, borderRadius: '5px', border: 1, borderColor: 'divider' }} />
        )
    );
}

const hasPicture = (source, field) => Boolean(source[field] || (source[`${field}_url`] && !source[`remove_${field}`]));

/** One place: venue, check-in area, photo and map. days: which days it is for; with several places the map is opened. */
function Place({ place, days, kiosks, collapsible }) {
    const [map, setMap] = useState(!collapsible);
    const radius = Number(place.geofence_radius) || DEFAULT_RADIUS;

    return (
        <Stack spacing={1.5} sx={collapsible ? { '& + &': { borderTop: 1, borderColor: 'divider', pt: 2 } } : undefined}>
            {days && <Typography sx={{ fontWeight: 600, fontSize: '0.9rem', color: 'primary.main' }}>{days}</Typography>}
            <Item label="Venue / Location">{place.location?.trim()}</Item>
            <Item label="Venue photo">{hasPicture(place, 'venue_photo') && <Picture source={place} field="venue_photo" alt="Venue" />}</Item>
            <Item label="Check-in area">Within {radius} meters of the pin</Item>
            <Item label="Kiosks" empty="All kiosks">
                {kiosks
                    .filter((kiosk) => place.kiosk_ids?.includes(kiosk.id))
                    .map((kiosk) => kiosk.code)
                    .join(', ')}
            </Item>
            {collapsible && (
                <Button size="small" onClick={() => setMap(!map)} aria-expanded={map} sx={{ alignSelf: 'flex-start' }}>
                    {map ? 'Hide map' : 'Show map'}
                </Button>
            )}
            {map && <GeofencePreview latitude={Number(place.latitude)} longitude={Number(place.longitude)} radius={radius} className="h-56" />}
        </Stack>
    );
}

/**
 * The activity form's last step: everything entered in the steps before, to check before saving.
 *
 * data: the form's values; days: the schedule [{ date, session, startTime, endTime, registrationMinutes }];
 * describeAudience(day): who can attend, in words (a day's, or the activity's when they are the same every day);
 * kiosks: the organizer's ([{ id, code }]);
 * placeOf(slot): a day's place, or null when every day is held at the same one (then it is in data);
 * onEdit(step): back to that step (1 to 3).
 */
export default function ActivityReview({ data, days, kiosks = [], describeAudience, placeOf = null, onEdit }) {
    const [all, setAll] = useState(false);
    const dates = datesOf(days);
    const listed = all ? dates : dates.slice(0, LISTED);
    const description = data.description ?? '';
    const separateAudiences = Boolean(data.separate_audiences);

    // days held at the same place are listed together
    const places = [];
    if (placeOf) {
        days.forEach((day) => {
            const place = placeOf(slotOf(day));
            const same = places.find(
                (entry) =>
                    [...(entry.place.kiosk_ids ?? [])].sort().join() === [...(place.kiosk_ids ?? [])].sort().join() &&
                    ['location', 'latitude', 'longitude', 'geofence_radius', 'venue_photo', 'venue_photo_url', 'remove_venue_photo'].every(
                        (field) => (entry.place[field] || null) === (place[field] || null),
                    ),
            );
            if (same) same.days.push(day);
            else places.push({ place, days: [day] });
        });
    }

    return (
        <Stack id="activityReview" spacing={2}>
            <Box>
                <Typography sx={{ fontWeight: 600 }}>Review the schedule</Typography>
                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                    Check that everything is correct. Nothing is saved yet.
                </Typography>
            </Box>

            <Box sx={twoColumns()}>
                <Section title="Schedule Details" onEdit={() => onEdit(1)}>
                    <Item label="Schedule Title">{data.schedule_title}</Item>
                    <Item label="Description">{description.replace(/<[^>]*>|&nbsp;/g, '').trim() && <RichText value={description} />}</Item>
                    <Item label="Poster">{hasPicture(data, 'poster') && <Picture source={data} field="poster" alt="Poster" />}</Item>
                </Section>

                <Section title="Schedule & Participants" onEdit={() => onEdit(2)}>
                    {!separateAudiences && <Item label="Participants">{describeAudience({ date: null })}</Item>}
                    <Item label="Late">From the start up to {LATE_MINUTES} minutes after it</Item>
                    <Item label="Absent">No Time In within {LATE_MINUTES} minutes after the start</Item>
                    {listed.map((date, index) => (
                        <Box key={date} sx={index ? { borderTop: 1, borderColor: 'divider', pt: 2 } : undefined}>
                            <Typography sx={{ fontWeight: 600, fontSize: '0.9rem', mb: 0.5 }}>
                                {dates.length > 1 && (
                                    <Box component="span" sx={{ color: 'primary.main' }}>
                                        Day {index + 1} ·{' '}
                                    </Box>
                                )}
                                {longDate(date)}
                            </Typography>
                            {days
                                .filter((day) => day.date === date)
                                .map((day) => (
                                    <Box key={slotOf(day)} sx={{ py: 0.5 }}>
                                        <Typography variant="body2">
                                            {sessionName(day, days) && `${sessionName(day, days)}: `}
                                            {day.startTime && day.endTime && `${shortTime(day.startTime)} – ${shortTime(day.endTime)}`}
                                        </Typography>
                                        <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                            Registration opens {day.registrationMinutes} minutes before
                                        </Typography>
                                        {separateAudiences && (
                                            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                                Participants: {describeAudience(day)}
                                            </Typography>
                                        )}
                                    </Box>
                                ))}
                        </Box>
                    ))}
                    {listed.length < dates.length && (
                        <Button onClick={() => setAll(true)} sx={{ alignSelf: 'center' }}>
                            Show all {dates.length} days
                        </Button>
                    )}
                </Section>
            </Box>

            <Section title="Location" onEdit={() => onEdit(3)}>
                {placeOf ? (
                    places.map((entry) => (
                        <Place
                            key={slotOf(entry.days[0])}
                            place={entry.place}
                            kiosks={kiosks}
                            days={entry.days.length === days.length ? null : entry.days.map((day) => dayTitle(day, days)).join(', ')}
                            collapsible={places.length > 1}
                        />
                    ))
                ) : (
                    <Place place={data} kiosks={kiosks} />
                )}
            </Section>
        </Stack>
    );
}
