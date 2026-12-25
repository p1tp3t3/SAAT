import jsQR from 'jsqr';
import { useCallback, useEffect, useRef, useState } from 'react';

// the target in the middle of the picture (ScanFrame), as a share of the picture's shorter side: read first
const TARGET = 0.75;
// the largest picture handed to jsQR (bigger is slower and no better)
const MAX_SIDE = 720;

/** The phone's own QR reader (BarcodeDetector), when the browser has one: faster and better than jsQR. */
async function nativeDetector() {
    try {
        if ('BarcodeDetector' in window && (await window.BarcodeDetector.getSupportedFormats()).includes('qr_code')) {
            return new window.BarcodeDetector({ formats: ['qr_code'] });
        }
    } catch {
        // no native reader: jsQR
    }
    return null;
}

/** Asks the camera to keep focusing by itself (phones that allow it), so a code held close stays sharp. */
async function keepFocusing(track) {
    try {
        const modes = track.getCapabilities?.().focusMode ?? [];
        if (modes.includes('continuous')) {
            await track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] });
        }
    } catch {
        // the camera keeps its own focus
    }
}

/**
 * Reads QR codes from the rear camera into a <video>.
 * When a code is found, `onDetect(value)` runs and scanning stops (the phone vibrates).
 * The target in the middle is read first (faster, and a small code fills more of it); every few frames the whole picture.
 * Returns [videoRef, status, start, stop, found]: found is true once a code was read (until the next start).
 */
export default function useQrScanner({ autoStart = false, onDetect } = {}) {
    const videoRef = useRef(null);
    const streamRef = useRef(null);
    const frameRef = useRef(null);
    const [status, setStatus] = useState('Waiting for QR code...');
    const [found, setFound] = useState(false);
    // always the latest onDetect (it may use the page's current state)
    const onDetectRef = useRef(onDetect);
    onDetectRef.current = onDetect;

    const stop = useCallback(() => {
        if (frameRef.current) {
            cancelAnimationFrame(frameRef.current);
            frameRef.current = null;
        }
        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
    }, []);

    const start = useCallback(async () => {
        if (!navigator.mediaDevices?.getUserMedia) {
            setStatus('Camera access is not available on this device.');
            return;
        }

        try {
            stop();
            setFound(false);
            setStatus('Waiting for QR code...');
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: false,
            });
            streamRef.current = stream;
            keepFocusing(stream.getVideoTracks()[0]);

            const video = videoRef.current;
            if (!video) {
                stop();
                return;
            }

            video.srcObject = stream;
            await video.play();

            const detector = await nativeDetector();
            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d', { willReadFrequently: true });
            let frame = 0;

            // one part of the picture (sx, sy, side w x h), made at most MAX_SIDE wide, through jsQR
            const readPart = (sx, sy, w, h) => {
                const scale = Math.min(1, MAX_SIDE / Math.max(w, h));
                canvas.width = Math.round(w * scale);
                canvas.height = Math.round(h * scale);
                context.drawImage(video, sx, sy, w, h, 0, 0, canvas.width, canvas.height);
                const image = context.getImageData(0, 0, canvas.width, canvas.height);
                return jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' })?.data ?? null;
            };

            const read = async () => {
                const { videoWidth: w, videoHeight: h } = video;
                if (detector) {
                    const codes = await detector.detect(video);
                    return codes[0]?.rawValue ?? null;
                }
                frame += 1;
                if (frame % 4 === 0) {
                    return readPart(0, 0, w, h);
                }
                const side = Math.round(Math.min(w, h) * TARGET);
                return readPart(Math.round((w - side) / 2), Math.round((h - side) / 2), side, side);
            };

            const scan = async () => {
                if (streamRef.current !== stream) {
                    return; // stopped (or started again)
                }
                if (video.videoWidth && video.videoHeight) {
                    let value = null;
                    try {
                        value = await read();
                    } catch {
                        // a frame that could not be read: try the next
                    }
                    if (streamRef.current !== stream) {
                        return;
                    }
                    if (value) {
                        setFound(true);
                        setStatus('QR code detected.');
                        navigator.vibrate?.(80);
                        onDetectRef.current?.(value);
                        return;
                    }
                }
                frameRef.current = requestAnimationFrame(scan);
            };

            frameRef.current = requestAnimationFrame(scan);
        } catch {
            setStatus('Camera permission was denied. Please allow camera access.');
        }
    }, [stop]);

    useEffect(() => {
        if (autoStart) {
            start();
        }

        return stop;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return [videoRef, status, start, stop, found];
}

/**
 * Same redirect rule as the Blade pages: follow any http(s) value after a short pause.
 */
export function followScannedUrl(value) {
    if (value.includes('/student/activities/') || value.includes('/activities/') || value.startsWith('http')) {
        setTimeout(() => {
            window.location.href = value;
        }, 700);
    }
}
