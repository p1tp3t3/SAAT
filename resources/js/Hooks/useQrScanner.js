import jsQR from 'jsqr';
import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Reads QR codes from the rear camera into a <video>.
 * When a code is found, `onDetect(value)` runs and scanning stops.
 * Returns [videoRef, status, start, stop].
 */
export default function useQrScanner({ autoStart = false, onDetect } = {}) {
    const videoRef = useRef(null);
    const streamRef = useRef(null);
    const frameRef = useRef(null);
    const [status, setStatus] = useState('Waiting for QR code...');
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
            setStatus('Waiting for QR code...');
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
            streamRef.current = stream;

            const video = videoRef.current;
            if (!video) {
                stop();
                return;
            }

            video.srcObject = stream;
            await video.play();

            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d', { willReadFrequently: true });

            const scan = () => {
                if (!video.videoWidth || !video.videoHeight) {
                    frameRef.current = requestAnimationFrame(scan);
                    return;
                }

                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                context.drawImage(video, 0, 0, canvas.width, canvas.height);
                const image = context.getImageData(0, 0, canvas.width, canvas.height);
                const code = jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' });

                if (code) {
                    setStatus(`QR detected: ${code.data}`);
                    onDetectRef.current?.(code.data);
                    return;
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

    return [videoRef, status, start, stop];
}

/**
 * Same redirect rule as the Blade pages: follow any http(s) value after a short pause.
 */
export function followScannedUrl(value) {
    if (value.includes('/participant/activities/') || value.includes('/activities/') || value.startsWith('http')) {
        setTimeout(() => {
            window.location.href = value;
        }, 700);
    }
}
