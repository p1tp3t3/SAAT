/**
 * The default location (Settings, administrators): where the maps start and new activity days are placed. Every page has it
 * (the shared prop defaultLocation); app.jsx keeps this up to date, so it is read when a map or a new day needs it.
 * Until it is set: the campus.
 */
export const DEFAULT_CENTER = { lat: 6.9091148, lng: 122.0655222, label: 'Pilar College, R.T. Lim Boulevard, Zamboanga City' };

/** location: { latitude, longitude, label } (the shared prop), or nothing (kept as it is). */
export function setDefaultLocation(location) {
    if (location && Number.isFinite(Number(location.latitude)) && Number.isFinite(Number(location.longitude))) {
        Object.assign(DEFAULT_CENTER, { lat: Number(location.latitude), lng: Number(location.longitude), label: location.label || DEFAULT_CENTER.label });
    }
}
