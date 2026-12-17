import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import TextInput from '@/Components/Inputs/TextInput';
import FaceCaptureModal from '@/Components/Modals/FaceCaptureModal';
import useKioskAttendance from '@/Hooks/useKioskAttendance';
import { useNotice } from '@/Providers/NoticeProvider';
import { loadFaceCheck } from '@/utils/faceCheck';
import Alert from '@mui/material/Alert';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { useEffect, useRef, useState } from 'react';

/** The tab goes back to the QR code when nothing was entered for this long (a student walked away). */
const IDLE = 60000;

/**
 * The kiosk's "Enter ID Number" tab, for students without internet on their phone: their ID number, then their photo and
 * confirmation (FaceCaptureModal). An organizer approves it. day: the schedule day (time slot) shown; shown: the tab is open;
 * several: other activities take attendance now too (the server finds the student's own);
 * opensNext: when attendance will be taken, or null when it is now; onDone: back to the QR code. What is still saved on this
 * device shows in any tab.
 */
export default function KioskIdCard({ activity, day, shown, opensNext, scanLabel, several, connection, onDone }) {
    const notify = useNotice();
    const { submit, saved, dismiss } = useKioskAttendance({ connection });
    const [idNumber, setIdNumber] = useState('');
    // what the photo is for: kept as it was when the student pressed Continue
    const [capture, setCapture] = useState(null);

    const waiting = saved.filter((entry) => !entry.refused);
    const refused = saved.filter((entry) => entry.refused);

    // loaded with the page, so the photo check also works when the connection is lost later
    useEffect(() => {
        loadFaceCheck().catch(() => {});
    }, []);

    const done = useRef(onDone);
    useEffect(() => {
        done.current = onDone;
    });
    useEffect(() => {
        if (!shown || capture) {
            return undefined;
        }
        const timer = setTimeout(() => {
            setIdNumber('');
            done.current();
        }, IDLE);
        return () => clearTimeout(timer);
    }, [shown, capture, idNumber]);

    const start = (event) => {
        event.preventDefault();
        if (idNumber.trim()) {
            setCapture({
                idNumber: idNumber.trim(),
                slot: day.slot,
                activityId: activity.id,
                submitUrl: activity.submit_url,
                title: several ? '' : activity.title,
                label: scanLabel,
                location: several ? '' : (day.location ?? activity.location ?? ''),
            });
        }
    };

    const send = async (photo) => {
        const { idNumber: number, slot, activityId, submitUrl } = capture;
        const result = await submit({ idNumber: number, slot, activityId, submitUrl, photo });
        notify(result.message, result.saved ? 'info' : 'success');
        setCapture(null);
        setIdNumber('');
        onDone();
    };

    return (
        <Box sx={{ textAlign: 'left' }}>
            {shown && (
                <Box sx={{ mt: 2.5 }}>
                    <Typography variant="body2" sx={{ color: 'text.secondary', textAlign: 'center' }}>
                        No internet on your phone? Enter your ID number and take your photo here. The organizer will approve it.
                    </Typography>
                    {opensNext ? (
                        <Alert severity="info" sx={{ mt: 2 }}>
                            {opensNext}
                        </Alert>
                    ) : (
                        <Box component="form" onSubmit={start} sx={{ mt: 2.5, display: 'flex', flexDirection: 'column', gap: 1.5 }}>
                            <TextInput
                                size="medium"
                                label="ID Number"
                                value={idNumber}
                                onChange={(event) => setIdNumber(event.target.value)}
                                autoComplete="off"
                                autoFocus
                                slotProps={{ htmlInput: { maxLength: 50 } }}
                            />
                            <PrimaryButton type="submit" size="large" disabled={!idNumber.trim()}>
                                Continue
                            </PrimaryButton>
                        </Box>
                    )}
                </Box>
            )}

            {waiting.length > 0 && (
                <Alert severity="info" sx={{ mt: 2 }}>
                    {waiting.length} {waiting.length === 1 ? 'attendance is' : 'attendances are'} saved on this kiosk and will be sent when the connection is back. Keep this page
                    open.
                </Alert>
            )}
            {refused.map((entry) => (
                <Alert key={entry.clientId} severity="error" onClose={() => dismiss(entry)} sx={{ mt: 1 }}>
                    <strong>{entry.idNumber}</strong> was not accepted: {entry.refused}
                </Alert>
            ))}

            <FaceCaptureModal
                show={Boolean(capture)}
                label={capture?.title ?? ''}
                location={capture?.location ?? ''}
                title={capture ? `${capture.label} · ${capture.idNumber}` : undefined}
                captureHint="Stand in front of the camera so your head and upper body fit the outline, then capture."
                onConfirm={send}
                onCancel={() => setCapture(null)}
            />
        </Box>
    );
}
