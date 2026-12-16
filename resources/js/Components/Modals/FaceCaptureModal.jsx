import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import DialogShell, { ModalBody, ModalFooter, ModalHeader } from '@/Components/Modals/DialogShell';
import Icon from '@/Components/Others/Icon';
import { faceProblem, loadFaceCheck } from '@/utils/faceCheck';
import Alert from '@mui/material/Alert';
import AlertTitle from '@mui/material/AlertTitle';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Checkbox from '@mui/material/Checkbox';
import FormControlLabel from '@mui/material/FormControlLabel';
import Typography from '@mui/material/Typography';
import { useCallback, useEffect, useRef, useState } from 'react';

/** The photo is a half-body portrait (head to waist), at most this tall in pixels. */
const PORTRAIT = 3 / 4;
const MAX_HEIGHT = 1280;

/** The live check of the student's position: a small picture, this often; given up when it cannot load in time. */
const CHECK_HEIGHT = 480;
const CHECK_EVERY = 300;
const LOAD_LIMIT = 15000;

const HINTS = {
    capture: 'Hold the phone at arm’s length so your head and upper body fit the outline, with the venue behind you, then capture.',
    review: 'Check that your upper body and the venue are both clearly visible, then tick the confirmation below to submit your attendance.',
};

/** The centre of the video cut to a portrait, mirrored like the preview the student saw. */
function grabPortrait(video, maxHeight = MAX_HEIGHT) {
    let sw = video.videoWidth;
    let sh = video.videoHeight;
    if (sw / sh > PORTRAIT) {
        sw = sh * PORTRAIT;
    } else {
        sh = sw / PORTRAIT;
    }
    const scale = Math.min(1, maxHeight / sh);
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(sw * scale);
    canvas.height = Math.round(sh * scale);
    const context = canvas.getContext('2d');
    context.translate(canvas.width, 0);
    context.scale(-1, 1);
    context.drawImage(video, (video.videoWidth - sw) / 2, (video.videoHeight - sh) / 2, sw, sh, 0, 0, canvas.width, canvas.height);
    context.setTransform(1, 0, 0, 1, 0, 0);
    return canvas;
}

/** Writes the activity and the time at the bottom of the photo (attendance evidence). */
function stamp(canvas, label) {
    const context = canvas.getContext('2d');
    const text = [label, new Date().toLocaleString('en', { dateStyle: 'medium', timeStyle: 'short' })].filter(Boolean).join(' · ');
    const fontSize = Math.max(14, Math.round(canvas.width * 0.035));
    const margin = Math.round(canvas.width * 0.04);
    const padding = Math.round(fontSize * 0.6);
    context.font = `600 ${fontSize}px sans-serif`;
    const width = Math.min(canvas.width - margin * 2, context.measureText(text).width + padding * 2);
    context.fillStyle = 'rgba(15,23,42,0.6)';
    context.beginPath();
    context.roundRect(margin, canvas.height - margin - fontSize - padding * 2, width, fontSize + padding * 2, 5);
    context.fill();
    context.fillStyle = '#ffffff';
    context.textBaseline = 'middle';
    context.fillText(text, margin + padding, canvas.height - margin - padding - fontSize / 2, width - padding * 2);
}

/** The half-body outline (head and shoulders) shown over the camera; green when the student is in the right position. */
function HalfBodyGuide({ ready }) {
    return (
        <Box
            component="svg"
            viewBox="0 0 300 400"
            preserveAspectRatio="xMidYMax meet"
            aria-hidden
            sx={{ pointerEvents: 'none', position: 'absolute', inset: 0, width: '100%', height: '100%' }}
        >
            <g fill="none" stroke={ready ? '#4ade80' : 'rgba(255,255,255,0.85)'} strokeWidth="3" strokeDasharray="10 8">
                <ellipse cx="150" cy="150" rx="58" ry="72" />
                <path d="M40 400 C 40 300, 90 255, 150 255 C 210 255, 260 300, 260 400" />
            </g>
        </Box>
    );
}

/**
 * The attendance photo: the student's half-body picture from the front camera, stamped with the activity and
 * the time. Once captured, the student ticks that they are at the activity before they can submit.
 * The photo can only be taken when one face is in the outline, looking at the camera (faceCheck). A device that cannot load
 * that check takes the photo without it.
 * onConfirm(blob) must return a promise; reject it with an Error to show the message and allow a retry.
 * label: the activity's name for the stamp; location: its venue (named in the disclaimer); onCancel() closes without submitting.
 * title and captureHint: other words for the heading and the instruction (the kiosk).
 */
export default function FaceCaptureModal({ show, label = '', location = '', title = 'Attendance Photo', captureHint = HINTS.capture, onConfirm, onCancel }) {
    const videoRef = useRef(null);
    const streamRef = useRef(null);
    const [cameraReady, setCameraReady] = useState(false);
    const [photo, setPhoto] = useState(null);
    const [previewUrl, setPreviewUrl] = useState(null);
    const [submitting, setSubmitting] = useState(false);
    const [agreed, setAgreed] = useState(false);
    const [message, setMessage] = useState(captureHint);
    // the live check: loading | problem (with what to fix) | ready | off (this device cannot check)
    const [position, setPosition] = useState({ state: 'loading' });
    const [capturing, setCapturing] = useState(false);
    const canCapture = cameraReady && !capturing && ['ready', 'off'].includes(position.state);

    // The dialog mounts its content a moment after it opens: attach the stream whenever the <video> appears.
    const attachVideo = useCallback((node) => {
        videoRef.current = node;
        if (node && streamRef.current && node.srcObject !== streamRef.current) {
            node.srcObject = streamRef.current;
            node.play().catch(() => {});
        }
    }, []);

    const stopCamera = useCallback(() => {
        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
        if (videoRef.current) {
            videoRef.current.srcObject = null;
        }
        setCameraReady(false);
    }, []);

    const startCamera = useCallback(async () => {
        stopCamera();
        setMessage(captureHint);

        if (!navigator.mediaDevices?.getUserMedia) {
            setMessage('Camera access is unavailable. Use a supported browser on HTTPS or localhost.');
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 } }, audio: false });
            streamRef.current = stream;
            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                await videoRef.current.play();
            }
            setCameraReady(true);
        } catch (error) {
            stopCamera();
            setMessage(
                error.name === 'NotAllowedError'
                    ? 'Camera permission was denied. Allow camera access in your browser settings and try again.'
                    : 'Unable to open a camera. Check that a camera is connected and not being used by another app.',
            );
        }
    }, [stopCamera, captureHint]);

    const clearPhoto = () => {
        setPhoto(null);
        setAgreed(false);
        setPreviewUrl((url) => {
            if (url) {
                URL.revokeObjectURL(url);
            }
            return null;
        });
    };

    useEffect(() => {
        if (show) {
            clearPhoto();
            startCamera();
        } else {
            stopCamera();
            clearPhoto();
        }

        return stopCamera;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [show]);

    useEffect(() => {
        if (!cameraReady) {
            return undefined;
        }
        let stopped = false;
        let timer = null;
        const set = (next) => !stopped && setPosition((old) => (old.state === next.state && old.problem === next.problem ? old : next));

        const check = async () => {
            const video = videoRef.current;
            if (video?.videoWidth > 100) {
                const problem = await faceProblem(grabPortrait(video, CHECK_HEIGHT));
                set(problem ? { state: 'problem', problem } : { state: 'ready' });
            }
            if (!stopped) {
                timer = setTimeout(run, CHECK_EVERY);
            }
        };
        const run = () => check().catch(() => set({ state: 'off' }));

        set({ state: 'loading' });
        const limit = setTimeout(() => set({ state: 'off' }), LOAD_LIMIT);
        loadFaceCheck()
            .then(() => !stopped && run())
            .catch(() => set({ state: 'off' }))
            .finally(() => clearTimeout(limit));

        return () => {
            stopped = true;
            clearTimeout(timer);
            clearTimeout(limit);
        };
    }, [cameraReady]);

    const capture = async () => {
        const video = videoRef.current;
        // (Chrome says 2 x 2 until the camera's first picture arrives: that would be an empty photo)
        if (!(video?.videoWidth > 100) || !(video?.videoHeight > 100)) {
            setMessage('The camera is not ready yet. Please wait a moment and try again.');
            return;
        }

        const canvas = grabPortrait(video);
        // the photo itself, not only the live picture: the student may have moved
        if (position.state !== 'off') {
            setCapturing(true);
            const problem = await faceProblem(canvas).catch(() => null);
            setCapturing(false);
            // (closed in the meantime)
            if (!streamRef.current) {
                return;
            }
            if (problem) {
                setMessage(`The photo was not taken. ${problem}`);
                return;
            }
        }
        stamp(canvas, label);
        canvas.toBlob(
            (blob) => {
                if (!blob || blob.size === 0 || blob.size > 5 * 1024 * 1024) {
                    setMessage('The photo is invalid or too large. Please retake it.');
                    return;
                }
                setPhoto(blob);
                setPreviewUrl(URL.createObjectURL(blob));
                setMessage(HINTS.review);
                stopCamera();
            },
            'image/jpeg',
            0.82,
        );
    };

    const retake = () => {
        clearPhoto();
        startCamera();
    };

    const cancel = () => {
        if (!submitting) {
            onCancel();
        }
    };

    const confirm = async () => {
        if (!photo || !agreed || submitting) {
            return;
        }
        setSubmitting(true);
        setMessage('Submitting attendance securely...');

        try {
            await onConfirm(photo);
        } catch (error) {
            setMessage(error.message || 'Attendance could not be recorded. Please try again.');
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <DialogShell show={show} onClose={cancel} maxWidth="xs" labelledBy="faceCaptureTitle">
            <ModalHeader id="faceCaptureTitle" title={title} onClose={submitting ? undefined : cancel} />
            <ModalBody>
                <Box sx={{ position: 'relative', overflow: 'hidden', borderRadius: '5px', bgcolor: 'black', aspectRatio: '3 / 4', maxHeight: '62vh', mx: 'auto' }}>
                    <Box
                        component="video"
                        ref={attachVideo}
                        autoPlay
                        playsInline
                        muted
                        // shown like a mirror (the photo is taken the same way)
                        sx={{ display: previewUrl ? 'none' : 'block', width: '100%', height: '100%', objectFit: 'cover', transform: 'scaleX(-1)' }}
                    />
                    {!previewUrl && <HalfBodyGuide ready={position.state === 'ready'} />}
                    {!previewUrl && cameraReady && position.state !== 'off' && (
                        <Typography
                            role="status"
                            sx={{
                                position: 'absolute',
                                top: 12,
                                left: 12,
                                right: 12,
                                px: 1.5,
                                py: 0.75,
                                borderRadius: '5px',
                                textAlign: 'center',
                                fontSize: 14,
                                fontWeight: 600,
                                color: 'white',
                                bgcolor: position.state === 'ready' ? 'rgba(21,128,61,0.9)' : 'rgba(15,23,42,0.8)',
                            }}
                        >
                            {{ loading: 'Getting the camera check ready…', ready: 'Good. You can capture now.' }[position.state] ?? position.problem}
                        </Typography>
                    )}
                    {previewUrl && (
                        <Box component="img" src={previewUrl} alt="Your attendance photo" sx={{ display: 'block', width: '100%', height: '100%', objectFit: 'cover' }} />
                    )}
                </Box>

                <Typography variant="body2" sx={{ color: 'text.secondary', mt: 1.5, minHeight: 20 }} role="status">
                    {message}
                </Typography>
                {/* after the capture: the student confirms they are at the activity (required to submit) */}
                {photo && (
                    <Box sx={{ mt: 1.5, px: 1.5, py: 1, border: 1, borderColor: agreed ? 'primary.main' : 'divider', borderRadius: '5px', transition: 'border-color 150ms' }}>
                        <FormControlLabel
                            sx={{ alignItems: 'flex-start', m: 0 }}
                            control={<Checkbox checked={agreed} disabled={submitting} onChange={(event) => setAgreed(event.target.checked)} sx={{ p: 0.5, mr: 1 }} />}
                            label={
                                <Typography variant="body2" sx={{ pt: 0.5 }}>
                                    I confirm that I am <strong>physically present</strong> at {label ? <strong>{label}</strong> : 'this activity'}
                                    {location ? (
                                        <>
                                            {' '}
                                            in <strong>{location}</strong>
                                        </>
                                    ) : null}
                                    , that this photo was taken of me just now, and that the attendance I submit is true.
                                </Typography>
                            }
                        />
                    </Box>
                )}
                {/* what the photo must show, shown under the camera */}
                <Alert severity="warning" icon={<Icon name="camera" className="h-5 w-5" />} sx={{ mt: 1.5, borderRadius: '5px' }}>
                    <AlertTitle sx={{ fontWeight: 700 }}>Show yourself and the venue</AlertTitle>
                    Take a <strong>half-body photo</strong> (head to waist) with the <strong>event location{location ? ` (${location})` : ''}</strong> clearly visible behind you.
                    Photos that do not show both may not be accepted as proof of attendance.
                </Alert>
                <Typography variant="caption" component="p" sx={{ color: 'text.secondary', mt: 1 }}>
                    The photo is used only as attendance evidence and is available to authorized activity administrators.
                </Typography>
            </ModalBody>
            <ModalFooter>
                {photo ? (
                    <>
                        <Button variant="outlined" disabled={submitting} onClick={retake}>
                            Retake
                        </Button>
                        <PrimaryButton disabled={submitting || !agreed} onClick={confirm}>
                            Submit Attendance
                        </PrimaryButton>
                    </>
                ) : (
                    <PrimaryButton disabled={!canCapture} onClick={capture} startIcon={<Icon name="camera" className="h-4 w-4" />}>
                        Capture
                    </PrimaryButton>
                )}
            </ModalFooter>
        </DialogShell>
    );
}
