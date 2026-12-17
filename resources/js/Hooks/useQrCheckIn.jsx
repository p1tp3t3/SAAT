import AttendanceResultDialog from '@/Components/Modals/AttendanceResultDialog';
import FaceCaptureModal from '@/Components/Modals/FaceCaptureModal';
import LocationFailedDialog from '@/Components/Modals/LocationFailedDialog';
import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { bestPosition, distanceInMeters, locationErrorMessage, locationVerdict } from '@/utils/geo';
import { playBeep } from '@/utils/sound';
import { usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import CircularProgress from '@mui/material/CircularProgress';
import Dialog from '@mui/material/Dialog';
import Typography from '@mui/material/Typography';
import { useRef, useState } from 'react';

/**
 * Checking in from a scanned activity QR code, right where it was scanned (no page change): the code is read,
 * the location taken, the check is asked of the server (AttendanceService, axios), then the student's half-body
 * photo, and the attendance is recorded.
 *
 *   const checkIn = useQrCheckIn({ activities, maxGpsAccuracy, onFinish: restartScanner });
 *   useQrScanner({ onDetect: (value) => { stopScanner(); checkIn.start(value); } });
 *   ...{checkIn.dialogs}
 *
 * activities: the activities the page knows (their geofence decides whether a location is required);
 * onFinish(recorded) runs when the check-in ends (recorded or not), e.g. to scan again.
 */
export default function useQrCheckIn({ activities = [], maxGpsAccuracy = 100, onFinish } = {}) {
    const { auth } = usePage().props;
    const [checking, setChecking] = useState(null); // { title, text } while the server is asked
    const [photoFor, setPhotoFor] = useState(null); // the activity awaiting the photo
    const [feedback, setFeedback] = useState(null);
    const [result, setResult] = useState(null);
    const pending = useRef(null); // { activityId, code, location } between the check and the photo

    const finish = (recorded) => {
        setChecking(null);
        onFinish?.(recorded);
    };

    const fail = (message) => {
        setChecking(null);
        setPhotoFor(null);
        pending.current = null;
        setFeedback(message);
        setTimeout(() => setFeedback(null), 2600);
        finish(false);
    };

    /** Starts the check-in for a scanned value (an activity QR code). */
    const start = async (value) => {
        const scanned = attendanceService.parseQr(value);
        if (!scanned) {
            fail("That isn't a SAAT activity QR code. Scan the code shown at the venue.");
            return;
        }

        const activity = activities.find((item) => item.id === scanned.activityId) ?? null;
        const title = activity?.title ?? 'the activity';
        const geofenced = Boolean(activity?.geofence_enabled && activity.latitude !== null && activity.longitude !== null);

        // the location (an unknown activity may need one: the server decides)
        setChecking({ title, text: 'Getting your location...' });
        let location = null;
        try {
            // the best reading over a few seconds (the first one is often a rough network fix)
            location = await bestPosition();
        } catch (error) {
            if (geofenced || !activity) {
                fail(locationErrorMessage(error));
                return;
            }
        }

        if (geofenced && location) {
            const distance = distanceInMeters(activity.latitude, activity.longitude, location.latitude, location.longitude);
            if (locationVerdict(distance, location.accuracy, Number(activity.geofence_radius ?? 100), maxGpsAccuracy) === 'imprecise') {
                fail('Your GPS accuracy is too low to confirm you are at the activity. Move to an area with a clearer signal (or turn on Wi-Fi) and try again.');
                return;
            }
        }

        // the server's check (eligibility, schedule, QR code, location): nothing is recorded yet
        setChecking({ title, text: 'Checking your attendance...' });
        // the server's activity: a kiosk's QR code is for all of the day's, and they have their own
        let theirs = null;
        const details = { userId: auth.user.id, code: scanned.code, location };
        try {
            const data = await attendanceService.checkInPreflight(scanned.activityId, details);
            if (!data.success || !data.preflight) {
                throw new Error(data.message || 'Attendance is not currently available.');
            }
            theirs = data.activity;
        } catch (error) {
            fail(error?.message || 'Unable to validate attendance right now. Please try again.');
            return;
        }

        pending.current = { activityId: scanned.activityId, ...details };
        setChecking(null);
        setPhotoFor(theirs ?? activity ?? { title });
    };

    /** The photo was taken and the student confirmed they are there: record the attendance (an Error keeps the photo dialog open). */
    const submit = async (photo) => {
        const { activityId, ...details } = pending.current;
        let data;
        try {
            data = await attendanceService.checkIn(activityId, { ...details, photo, agreed: true });
        } catch (error) {
            throw new Error(error?.message || 'Attendance could not be recorded. Please try again.');
        }
        if (!data.success) {
            throw new Error(data.message || 'Attendance could not be recorded.');
        }
        pending.current = null;
        setPhotoFor(null);
        playBeep();
        setResult(data);
        finish(true);
    };

    const cancelPhoto = () => {
        pending.current = null;
        setPhotoFor(null);
        finish(false);
    };

    const dialogs = (
        <>
            <Dialog open={Boolean(checking)} maxWidth="xs" fullWidth aria-labelledby="qrCheckInTitle">
                <Box sx={{ p: 3, display: 'flex', alignItems: 'center', gap: 2 }}>
                    <CircularProgress size={28} />
                    <Box sx={{ minWidth: 0 }}>
                        <Typography id="qrCheckInTitle" sx={{ fontWeight: 600 }} noWrap>
                            {checking ? `Checking in to ${checking.title}` : ''}
                        </Typography>
                        <Typography variant="body2" sx={{ color: 'text.secondary' }} role="status">
                            {checking?.text}
                        </Typography>
                    </Box>
                </Box>
            </Dialog>
            <FaceCaptureModal show={Boolean(photoFor)} label={photoFor?.title ?? ''} location={photoFor?.location ?? ''} onConfirm={submit} onCancel={cancelPhoto} />
            <LocationFailedDialog message={feedback} />
            <AttendanceResultDialog result={result} doneHref={route('participant.history')} />
        </>
    );

    return { start, busy: Boolean(checking || photoFor), dialogs };
}
