import Service from '@/Services/Service';

/**
 * Attendance API: marking Time In / Time Out, the live feeds, photos and the PDF report.
 */
export default class AttendanceService extends Service {
    /**
     * Mark attendance for an activity (Time In before it ends, Time Out after).
     * payload: a FormData (face photo, location...) or a plain object.
     */
    scan(activityId, payload = {}) {
        return this.sendPostData('activities.attendance.scan', activityId, payload);
    }

    /**
     * Location / eligibility check without recording anything (the "preflight" before the face photo).
     */
    preflight(activityId, payload) {
        if (payload instanceof FormData) {
            payload.set('preflight', '1');
            return this.scan(activityId, payload);
        }
        return this.scan(activityId, { ...payload, preflight: 1 });
    }

    /**
     * A scanned activity QR code ("…/participant/activities/{key}?scan=1&code=…") as { activityId, code }
     * (activityId: the activity's encrypted key, as its id on the pages),
     * or null when the value is not one.
     */
    parseQr(value) {
        try {
            const url = new URL(String(value), window.location.origin);
            const match = url.pathname.match(/\/participant\/activities\/([A-Za-z0-9_-]+)\/?$/);
            const code = url.searchParams.get('code');
            return match && code ? { activityId: match[1], code } : null;
        } catch {
            return null;
        }
    }

    /**
     * The check-in's form: who, the QR code (when there is one), the location and the photo.
     * details: { userId, code, location: { latitude, longitude, accuracy } | null, photo: Blob | null, preflight }
     */
    checkInData({ userId, code = null, location = null, photo = null, preflight = false }) {
        const data = new FormData();
        data.set('user_id', String(userId));
        data.set('preflight', preflight ? '1' : '0');
        data.set('source', code ? 'qr' : 'manual');
        if (code) {
            data.set('qr_code', code);
        }
        if (location) {
            data.set('latitude', String(location.latitude));
            data.set('longitude', String(location.longitude));
            data.set('accuracy', String(location.accuracy));
        }
        if (photo) {
            data.set('face_photo', photo, 'attendance.jpg');
        }
        return data;
    }

    /** Check-in step 1: eligibility, schedule, QR code and location are checked; nothing is recorded yet. */
    checkInPreflight(activityId, details) {
        return this.scan(activityId, this.checkInData({ ...details, preflight: true }));
    }

    /** Check-in step 2: records the Time In / Time Out with the student's photo. */
    checkIn(activityId, details) {
        return this.scan(activityId, this.checkInData({ ...details, preflight: false }));
    }

    /** Latest attendance log of an activity: { attendances: [...], count }. */
    fetchLog(activityId) {
        return this.fetch('admin.activities.attendance.updates', activityId);
    }

    /**
     * Calls `callback({ attendance_id, date, mode })` each time a Time In / Time Out is recorded for the activity
     * (App\Events\AttendanceEvent over Reverb). Returns the function that stops it, or null without Echo.
     */
    onAttendance(activityId, callback) {
        return this.broadcast(`activities.${activityId}`, '.attendance.recorded', callback, { private: true });
    }

    /** Calls `callback` when someone checks in, on the kiosk's public channel (no sign-in needed). */
    onKioskAttendance(channel, callback) {
        return this.broadcast(channel, '.attendance.recorded', callback);
    }

    /** The kiosk's live feed, from its signed link (the kiosk opens without signing in). */
    fetchKioskFeed(url) {
        return this.request({ method: 'get', url });
    }

    /** URL of a captured attendance photo (for <img src>). */
    photoUrl(activityId, attendanceId) {
        return this.url('admin.activities.attendance.photo', [activityId, attendanceId]);
    }

    /** Download the attendance report as a PDF, with the same filters as the report page. */
    exportReport(filters = {}) {
        const query = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== '' && value !== null && value !== undefined));
        return this.downloadFile('admin.reports.attendance.export', {}, query);
    }
}

export const attendanceService = new AttendanceService();
