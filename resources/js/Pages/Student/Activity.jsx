import BackButton from '@/Components/Buttons/BackButton';
import RichText from '@/Components/Others/RichText';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import ActivityScheduleTable from '@/Components/Lists/ActivityScheduleTable';
import LocationCheckCard from '@/Components/Cards/LocationCheckCard';
import SectionCard from '@/Components/Cards/SectionCard';
import AttendanceResultDialog from '@/Components/Modals/AttendanceResultDialog';
import FaceCaptureModal from '@/Components/Modals/FaceCaptureModal';
import CheckInPayload from '@/Payloads/Attendance/CheckInPayload';
import LocationFailedDialog from '@/Components/Modals/LocationFailedDialog';
import BottomNav from '@/Components/Others/BottomNav';
import Icon from '@/Components/Others/Icon';
import StatusChip from '@/Components/Others/StatusChip';
import { usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Stack from '@mui/material/Stack';
import Typography from '@mui/material/Typography';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { playBeep } from '@/utils/sound';
import { bestPosition, distanceInMeters, formatDistance, geofenceStatus, locationVerdict } from '@/utils/geo';
import { datesOf, differs, eachDay, registrationText } from '@/utils/schedule';
import { useCallback, useEffect, useRef, useState } from 'react';

// ServiceError already carries the server's action / distance message.
const errorMessage = (error, fallback) => error?.message || fallback;

function Detail({ label, value }) {
    return (
        <Box>
            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                {label}
            </Typography>
            <Typography sx={{ fontWeight: 600 }}>{value}</Typography>
        </Box>
    );
}

/** An empty image slot (no poster / no venue photo yet). */
function NoImage({ icon, text }) {
    return (
        <Box sx={{ py: 5, px: 2, display: 'grid', placeItems: 'center', gap: 1, textAlign: 'center', color: 'text.disabled', bgcolor: 'action.hover' }}>
            <Icon name={icon} className="h-8 w-8" />
            <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                {text}
            </Typography>
        </Box>
    );
}

/**
 * Takes the QR's scan and code out of the address bar (the code is already read), so it is not shown, shared or
 * kept in the history. Inertia's own record of the page's address is updated with it.
 */
function removeQrFromAddress() {
    const url = new URL(window.location.href);
    if (!url.searchParams.has('code') && !url.searchParams.has('scan')) {
        return;
    }
    url.searchParams.delete('scan');
    url.searchParams.delete('code');
    const clean = url.pathname + url.search + url.hash;
    const state = window.history.state;
    window.history.replaceState(state?.page?.url ? { ...state, page: { ...state.page, url: clean } } : state, '', clean);
}

/**
 * Activity details, poster and venue. Students check in by scanning the activity's QR code: the scanner opens this
 * page with ?scan=1&code=... and the check-in starts by itself (eligibility / location check, the student's
 * half-body photo, then submit; Try Again after a failed attempt). Opened any other way, the page points to the Scanner.
 */
export default function Activity({ activity, maxGpsAccuracy }) {
    const { auth } = usePage().props;
    // an activity of several days: students check in on each day
    const multiDay = activity.schedule?.length > 1;
    const geofenceEnabled = activity.geofence_enabled && activity.latitude !== null && activity.longitude !== null;
    const radius = Number(activity.geofence_radius ?? 100);
    // Opened from the activity's QR (?scan=1&code=...): read once, then taken out of the address bar (see below).
    const [{ fromQr, qrCode }] = useState(() => {
        const params = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '');
        const scanned = params.get('scan') === '1';
        return { fromQr: scanned, qrCode: scanned ? params.get('code') : null };
    });
    // the code it carried is checked by the server
    const scannedCode = useRef(qrCode);

    const [buttonText, setButtonText] = useState('Try Again');
    // check-in is not offered once the activity is over or cancelled
    const canMark = !['completed', 'cancelled'].includes(activity.status);
    const [busy, setBusy] = useState(false);
    const [status, setStatus] = useState('');
    const [live, setLive] = useState({ me: null, distance: '--', accuracy: '--', text: 'Getting your location...', tone: 'neutral', error: null });
    const [faceOpen, setFaceOpen] = useState(false);
    const [feedback, setFeedback] = useState(null);
    const [success, setSuccess] = useState(null);
    const pending = useRef(null);
    const watchId = useRef(null);
    // the live map's latest reading: the check-in reuses it while it is fresh
    const lastFix = useRef(null);

    const flashFailure = (message) => {
        setFeedback(message);
        setTimeout(() => setFeedback(null), 2600);
    };

    // with the photo goes the student's confirmation that they are at the activity (ticked in the photo dialog)
    const checkInPayload = (location, preflight, photo = null) =>
        new CheckInPayload({ userId: auth.user.id, code: scannedCode.current, location, photo, preflight, agreed: Boolean(photo) });

    const post = (params) => attendanceService.scan(activity.id, params);

    // Live distance tracking (geofenced activities only).
    const stopWatch = useCallback(() => {
        if (watchId.current !== null && navigator.geolocation) {
            navigator.geolocation.clearWatch(watchId.current);
            watchId.current = null;
        }
    }, []);

    const startWatch = useCallback(() => {
        if (!geofenceEnabled) return;

        const onError = (error) => {
            let message = 'Your current location could not be determined.';
            if (error.code === 1) message = 'Location permission is required to determine your distance from the activity.';
            else if (error.code === 3) message = 'Location detection timed out. Please try again.';
            setLive((current) => ({ ...current, error: message, text: 'Unable to determine your location.', tone: 'error' }));
        };

        if (!navigator.geolocation) {
            onError({ code: 2 });
            return;
        }

        stopWatch();
        setLive((current) => ({ ...current, text: 'Getting your location...', tone: 'neutral' }));
        watchId.current = navigator.geolocation.watchPosition(
            (position) => {
                const { latitude, longitude, accuracy } = position.coords;
                lastFix.current = { latitude, longitude, accuracy, at: Date.now() };
                const distance = distanceInMeters(activity.latitude, activity.longitude, latitude, longitude);
                const { text, tone } = geofenceStatus(distance, accuracy, radius, maxGpsAccuracy);

                setLive({ me: { lat: latitude, lng: longitude, accuracy }, distance: formatDistance(distance), accuracy: `±${Math.round(accuracy)} m`, text, tone, error: null });
            },
            onError,
            { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 },
        );
    }, [activity.latitude, activity.longitude, geofenceEnabled, maxGpsAccuracy, radius, stopWatch]);

    useEffect(() => {
        startWatch();
        return stopWatch;
    }, [startWatch, stopWatch]);

    const preflight = async (location = null) => {
        setBusy(true);
        setButtonText('Checking attendance...');
        setStatus('Checking your activity eligibility, schedule, and location...');

        try {
            const data = await post(checkInPayload(location, true));
            if (!data.success || !data.preflight) {
                throw new Error(data.message || 'Attendance is not currently available.');
            }
            pending.current = location;
            setStatus(data.message);
            setButtonText('Complete face capture...');
            setFaceOpen(true);
        } catch (error) {
            const message = errorMessage(error, 'Unable to validate attendance right now. Please try again.');
            // a QR code the server refused: the next try goes without it
            if (/QR code/i.test(message)) {
                scannedCode.current = null;
            }
            setStatus(message);
            flashFailure(message);
            setBusy(false);
            setButtonText('Try Again');
        }
    };

    /**
     * The student's position: the live map's reading when it is under 15 s old, else the first of the live
     * map's next reading or a fresh one (high accuracy first, then normal accuracy, which laptops answer faster).
     */
    const locate = () =>
        new Promise((resolve, reject) => {
            const fresh = () => (lastFix.current && Date.now() - lastFix.current.at < 15000 ? lastFix.current : null);
            if (fresh()) {
                resolve(fresh());
                return;
            }

            let done = false;
            let poll = null;
            const finish = (callback, value) => {
                if (!done) {
                    done = true;
                    clearInterval(poll);
                    callback(value);
                }
            };
            poll = setInterval(() => fresh() && finish(resolve, fresh()), 250);

            const ask = (highAccuracy) =>
                navigator.geolocation.getCurrentPosition(
                    ({ coords }) => finish(resolve, { latitude: coords.latitude, longitude: coords.longitude, accuracy: coords.accuracy }),
                    (error) => (error.code === 3 && highAccuracy ? ask(false) : finish(reject, error)),
                    { enableHighAccuracy: highAccuracy, timeout: highAccuracy ? 15000 : 20000, maximumAge: 15000 },
                );
            ask(true);
        });

    const requestLocation = (attempt = 1) => {
        if (!geofenceEnabled) {
            preflight();
            return;
        }

        if (!navigator.geolocation) {
            const message = 'Unable to determine your current location. Please enable location services and try again.';
            setStatus(message);
            flashFailure(message);
            return;
        }

        setBusy(true);
        setButtonText('Getting your location...');
        setStatus('Getting your location...');

        locate()
            .then(({ latitude, longitude, accuracy }) => {
                const distance = distanceInMeters(activity.latitude, activity.longitude, latitude, longitude);
                const summary = `Distance from activity: ${distance.toFixed(1)} meters. GPS accuracy: ${accuracy.toFixed(1)} meters.`;
                setStatus(summary);
                const verdict = locationVerdict(distance, accuracy, radius, maxGpsAccuracy);

                // a rough reading: watch the location for a few seconds for a better one before giving up
                if (verdict === 'imprecise' && attempt < 2) {
                    setStatus(`${summary} Improving the location reading...`);
                    bestPosition()
                        .then((better) => {
                            lastFix.current = { ...better, at: Date.now() };
                            requestLocation(attempt + 1);
                        })
                        .catch(() => requestLocation(attempt + 1));
                    return;
                }

                if (verdict === 'imprecise') {
                    const message = 'Your GPS accuracy is too low to confirm you are at the activity. Move to an area with a clearer signal (or turn on Wi-Fi) and try again.';
                    setStatus(message);
                    flashFailure(message);
                    setBusy(false);
                    setButtonText('Try Again');
                    return;
                }

                // Near the boundary: take one more (new) reading before deciding.
                if (attempt < 2 && verdict === 'edge') {
                    lastFix.current = null;
                    setStatus(`${summary} Checking your location again...`);
                    setTimeout(() => requestLocation(attempt + 1), 250);
                    return;
                }

                preflight({ latitude, longitude, accuracy });
            })
            .catch((error) => {
                setBusy(false);
                setButtonText('Try Again');
                let message = "Unable to determine your current location. Please check your device's location services and try again.";
                if (error.code === 1) message = 'Location permission is required to mark attendance. Please enable location access for this website and try again.';
                else if (error.code === 3) message = 'Getting your location took too long. Make sure location services are on, then try again.';
                setStatus(message);
                flashFailure(message);
            });
    };

    useEffect(() => {
        if (fromQr) {
            removeQrFromAddress();
            requestLocation();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const submitWithPhoto = async (photo) => {
        try {
            const data = await post(checkInPayload(pending.current, false, photo));
            if (!data.success) {
                throw new Error(data.message || 'Attendance could not be recorded.');
            }
            stopWatch();
            setFaceOpen(false);
            playBeep();
            setStatus(data.message || 'Attendance recorded.');
            setSuccess(data);
            setBusy(false);
            setButtonText('Try Again');
        } catch (error) {
            throw new Error(errorMessage(error, 'Attendance could not be recorded. Please try again.'));
        }
    };

    /** Try Again after a failed QR check-in: the same scanned code, checked again. */
    const markAttendance = () => requestLocation();

    const cancelCapture = () => {
        setFaceOpen(false);
        pending.current = null;
        setBusy(false);
        setButtonText('Try Again');
        setStatus('Attendance capture cancelled.');
    };

    return (
        <>
            <PageMeta title={activity.title} />
            <PageHeader
                title={activity.title}
                subtitle="Its details, and where to check in"
                action={
                    <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                        <StatusChip status={activity.status} />
                        <BackButton href={route('student.activities.index')} />
                    </Stack>
                }
            />
            {/* phones: details, poster, venue, check in; wide screens: details + check in, and the images beside them */}
            <Box
                sx={{
                    display: 'grid',
                    gap: 3,
                    alignItems: 'start',
                    gridTemplateColumns: { xs: 'minmax(0, 1fr)', lg: 'minmax(0, 2fr) minmax(0, 1fr)' },
                    gridTemplateAreas: { xs: '"details" "images" "checkin"', lg: '"details images" "checkin images"' },
                    gridTemplateRows: { lg: 'auto 1fr' },
                    // room for the bottom bar on phones
                    pb: { xs: 12, lg: 0 },
                }}
            >
                <SectionCard title="Details" sx={{ gridArea: 'details' }}>
                    <Box sx={{ display: 'grid', gap: 2, gridTemplateColumns: { xs: 'repeat(2, minmax(0, 1fr))', md: 'repeat(4, minmax(0, 1fr))' } }}>
                        <Detail label="Schedule" value={activity.schedule_title} />
                        <Detail
                            label="Date"
                            value={
                                datesOf(activity.schedule).length > 1
                                    ? `${activity.start_day} – ${activity.end_day} (${datesOf(activity.schedule).length} days)`
                                    : (activity.start_day ?? 'TBA')
                            }
                        />
                        <Detail
                            label="Time"
                            value={multiDay ? differs(activity.schedule, 'see below') : [activity.start_time, activity.end_time].filter(Boolean).join(' – ') || 'TBA'}
                        />
                        <Detail label="Registration" value={registrationText(activity, 'see below')} />
                        <Detail label={activity.separate_locations ? 'Location (this day)' : 'Location'} value={activity.location || 'TBA'} />
                        <Detail label="Location check" value={geofenceEnabled ? `Within ${Math.round(radius)} m` : 'Not required'} />
                    </Box>
                    <Typography variant="body2" sx={{ color: 'text.secondary', mt: 2.5 }}>
                        Description
                    </Typography>
                    {activity.description ? (
                        <RichText value={activity.description} sx={{ lineHeight: 1.7, mt: 0.25 }} />
                    ) : (
                        <Typography sx={{ lineHeight: 1.7, mt: 0.25 }}>No additional details provided for this activity.</Typography>
                    )}
                    {multiDay && (
                        <>
                            <Typography variant="body2" sx={{ color: 'text.secondary', mt: 2.5, mb: 0.5 }}>
                                Schedule · check in {eachDay(activity.schedule) === 'each day' ? 'on each day' : 'at each time slot'}
                            </Typography>
                            <ActivityScheduleTable list={activity.schedule} showLocation={activity.separate_locations} stackBelow="sm" />
                        </>
                    )}
                </SectionCard>

                <Stack spacing={3} sx={{ gridArea: 'images', position: { lg: 'sticky' }, top: { lg: 16 } }}>
                    <SectionCard title="Poster" padded={false}>
                        {activity.poster_url ? (
                            <Box
                                component="img"
                                src={activity.poster_url}
                                alt={`Poster: ${activity.title}`}
                                sx={{ display: 'block', width: '100%', maxHeight: 520, objectFit: 'contain', bgcolor: 'action.hover' }}
                            />
                        ) : (
                            <NoImage icon="image" text="No poster for this activity." />
                        )}
                    </SectionCard>
                    <SectionCard title="Venue" padded={false}>
                        {activity.venue_photo_url ? (
                            <Box
                                component="img"
                                src={activity.venue_photo_url}
                                alt={`Venue: ${activity.location || activity.title}`}
                                sx={{ display: 'block', width: '100%', aspectRatio: '4 / 3', objectFit: 'cover' }}
                            />
                        ) : (
                            <NoImage icon="location" text="No venue photo yet." />
                        )}
                        <Box sx={{ px: 2.5, py: 1.5, display: 'flex', alignItems: 'center', gap: 1, color: 'text.secondary', borderTop: 1, borderColor: 'divider' }}>
                            <Icon name="location" className="h-4 w-4 shrink-0" />
                            <Typography variant="body2" sx={{ fontWeight: 600, color: 'text.primary' }}>
                                {activity.location || 'Location to be announced'}
                            </Typography>
                        </Box>
                    </SectionCard>
                </Stack>

                <Box sx={{ gridArea: 'checkin', minWidth: 0 }}>
                    <LocationCheckCard
                        activity={activity}
                        geofenceEnabled={geofenceEnabled}
                        live={live}
                        radius={radius}
                        onRefresh={startWatch}
                        open={canMark}
                        onRetry={canMark && scannedCode.current ? markAttendance : null}
                        busy={busy}
                        buttonText={buttonText}
                        status={status}
                    />
                </Box>
            </Box>

            <FaceCaptureModal show={faceOpen} label={activity.title} location={activity.location ?? ''} onConfirm={submitWithPhoto} onCancel={cancelCapture} />
            <LocationFailedDialog message={feedback} />
            <AttendanceResultDialog result={success} doneHref={route('student.history')} />
            <BottomNav hideFrom="lg" />
        </>
    );
}
