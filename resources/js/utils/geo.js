/** Great-circle distance in metres between two points (haversine). */
export function distanceInMeters(fromLat, fromLng, toLat, toLng) {
    const toRadians = (value) => (value * Math.PI) / 180;
    const deltaLat = toRadians(toLat - fromLat);
    const deltaLng = toRadians(toLng - fromLng);
    const haversine = Math.sin(deltaLat / 2) ** 2 + Math.cos(toRadians(fromLat)) * Math.cos(toRadians(toLat)) * Math.sin(deltaLng / 2) ** 2;

    return 6371000 * 2 * Math.atan2(Math.sqrt(haversine), Math.sqrt(1 - haversine));
}

export const formatDistance = (distance) => (distance >= 1000 ? `${(distance / 1000).toFixed(1)} km away` : `${Math.round(distance)} meters away`);

/**
 * Where a reading puts the participant: inside | edge | outside | imprecise.
 * A reading that places them inside the area counts, however rough (the accuracy is the device's own figure, so
 * refusing it would only turn away people who are there). A reading outside the area that is rougher than
 * maxAccuracy is "imprecise" (they may be inside: try again). Same rule as the server (AttendanceController::scan).
 */
export function locationVerdict(distance, accuracy, radius, maxAccuracy) {
    if (!Number.isFinite(accuracy) || !Number.isFinite(distance)) {
        return 'imprecise';
    }
    if (distance <= radius) {
        return 'inside';
    }
    if (accuracy > maxAccuracy) {
        return 'imprecise';
    }

    return distance <= radius + accuracy ? 'edge' : 'outside';
}

/**
 * Where the participant stands relative to a geofence: { text, tone } with tone ok | warning | error.
 * The same rules the activity page uses before marking attendance.
 */
export function geofenceStatus(distance, accuracy, radius, maxAccuracy) {
    return {
        inside: { text: 'Within the activity area', tone: 'ok' },
        edge: { text: 'Near the edge of the activity area', tone: 'warning' },
        outside: { text: 'Outside the activity area', tone: 'error' },
        imprecise: { text: 'GPS accuracy is too low to tell where you are', tone: 'warning' },
    }[locationVerdict(distance, accuracy, radius, maxAccuracy)];
}

/**
 * The device's position as { latitude, longitude, accuracy }: an accurate fix first (15 s), then a normal one
 * (20 s, which laptops answer faster). Rejects with the GeolocationPositionError (code 1 denied, 3 timed out).
 */
export function currentPosition() {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) {
            reject({ code: 2 });
            return;
        }
        const ask = (highAccuracy) =>
            navigator.geolocation.getCurrentPosition(
                ({ coords }) => resolve({ latitude: coords.latitude, longitude: coords.longitude, accuracy: coords.accuracy }),
                (error) => (error.code === 3 && highAccuracy ? ask(false) : reject(error)),
                { enableHighAccuracy: highAccuracy, timeout: highAccuracy ? 15000 : 20000, maximumAge: 15000 },
            );
        ask(true);
    });
}

/** What to tell the student when their location could not be read. */
export function locationErrorMessage(error) {
    if (error?.code === 1) return 'Location permission is required to mark attendance. Please enable location access for this website and try again.';
    if (error?.code === 3) return 'Getting your location took too long. Make sure location services are on, then try again.';
    return "Unable to determine your current location. Please check your device's location services and try again.";
}

/**
 * The most accurate position seen within `ms` (watching the location, as laptops refine their Wi-Fi fix over a few
 * seconds); it stops early on a reading within `goodEnough` metres. Falls back to currentPosition() when the watch
 * gives nothing. Resolves { latitude, longitude, accuracy }; rejects like currentPosition().
 */
export function bestPosition(ms = 8000, goodEnough = 30) {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) {
            reject({ code: 2 });
            return;
        }

        let best = null;
        let done = false;
        const finish = () => {
            if (done) return;
            done = true;
            navigator.geolocation.clearWatch(watch);
            clearTimeout(timer);
            if (best) {
                resolve(best);
            } else {
                currentPosition().then(resolve, reject);
            }
        };
        const watch = navigator.geolocation.watchPosition(
            ({ coords }) => {
                if (!best || coords.accuracy < best.accuracy) {
                    best = { latitude: coords.latitude, longitude: coords.longitude, accuracy: coords.accuracy };
                }
                if (coords.accuracy <= goodEnough) {
                    finish();
                }
            },
            (error) => {
                if (error.code === 1) {
                    done = true;
                    navigator.geolocation.clearWatch(watch);
                    clearTimeout(timer);
                    reject(error);
                }
            },
            { enableHighAccuracy: true, maximumAge: 0, timeout: ms },
        );
        const timer = setTimeout(finish, ms);
    });
}
