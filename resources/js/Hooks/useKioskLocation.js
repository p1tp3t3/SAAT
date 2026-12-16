import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { distanceInMeters } from '@/utils/geo';
import { useEffect, useRef, useState } from 'react';

/** Sent again once it moved this many meters, or after this long (so the map says it is recent). */
const MOVED = 10;
const AGAIN = 300000;
const CHECK = 3000;

/**
 * The kiosk sends where its device is, for the organizers' and the students' maps.
 * Returns false when the device does not share its location (not allowed, or not possible), else true.
 */
export default function useKioskLocation(url, connection) {
    const [shared, setShared] = useState(true);
    const here = useRef(null);
    const sent = useRef(null);

    useEffect(() => {
        if (!navigator.geolocation) {
            setShared(false);
            return undefined;
        }
        const watch = navigator.geolocation.watchPosition(
            ({ coords }) => {
                here.current = { latitude: coords.latitude, longitude: coords.longitude, accuracy: coords.accuracy };
                setShared(true);
            },
            // (a moment without a signal is not a refusal: the last place stays)
            (error) => (error.code === 1 || !here.current) && setShared(false),
            { enableHighAccuracy: true, maximumAge: 30000, timeout: 30000 },
        );
        return () => navigator.geolocation.clearWatch(watch);
    }, []);

    useEffect(() => {
        if (connection !== 'online') {
            return undefined;
        }
        let sending = false;
        const send = async () => {
            const place = here.current;
            const last = sent.current;
            const due = place && (!last || Date.now() - last.at > AGAIN || distanceInMeters(last.place.latitude, last.place.longitude, place.latitude, place.longitude) > MOVED);
            if (!due || sending) {
                return;
            }
            sending = true;
            try {
                await attendanceService.sendKioskLocation(url, place);
                sent.current = { place, at: Date.now() };
            } catch {
                // tried again at the next check
            } finally {
                sending = false;
            }
        };
        const first = setTimeout(send, 3000);
        const timer = setInterval(send, CHECK);
        return () => {
            clearTimeout(first);
            clearInterval(timer);
        };
    }, [url, connection]);

    return shared;
}
