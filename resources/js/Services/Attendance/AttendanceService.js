import CheckInPayload from '@/Payloads/Attendance/CheckInPayload';
import KioskAttendancePayload from '@/Payloads/Attendance/KioskAttendancePayload';
import KioskLocationPayload from '@/Payloads/Attendance/KioskLocationPayload';
import Service from '@/Services/Service';

/**
 * Attendance API: marking Time In / Time Out, the live feeds, photos and the PDF report.
 */
export default class AttendanceService extends Service {
    /**
     * Mark attendance for an activity (Time In before it ends, Time Out after).
     * payload: a CheckInPayload (face photo, location...), a FormData or a plain object.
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

    /** Check-in step 1: eligibility, schedule, QR code and location are checked; nothing is recorded yet. */
    checkInPreflight(activityId, details) {
        return this.scan(activityId, new CheckInPayload({ ...details, preflight: true }));
    }

    /** Check-in step 2: records the Time In / Time Out with the student's photo and their confirmation (agreed). */
    checkIn(activityId, details) {
        return this.scan(activityId, new CheckInPayload({ ...details, preflight: false }));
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

    /**
     * Calls `callback` when someone checks in, and when a student submitted with a kiosk's QR code (it gets a new one), on the
     * kiosks' public channel (no sign-in needed).
     */
    onKioskAttendance(channel, callback) {
        const stops = ['.attendance.recorded', '.kiosk.scanned'].map((event) => this.broadcast(channel, event, callback));
        return stops.every(Boolean) ? () => stops.forEach((stop) => stop()) : null;
    }

    /** The kiosk's live feed, from its signed link (the kiosk opens without signing in). */
    fetchKioskFeed(url) {
        return this.request({ method: 'get', url, timeout: 15000 });
    }

    /**
     * Attendance by ID number at the kiosk, to its signed link (useKioskAttendance). A connection that never answers counts as
     * none; sending it again is safe (the same clientId is saved once).
     */
    submitKiosk(url, entry) {
        return this.request({ method: 'post', url, data: new KioskAttendancePayload(entry), timeout: 30000 });
    }

    /** Where the kiosk's device is, to its signed link (useKioskLocation). */
    sendKioskLocation(url, place) {
        return this.request({ method: 'post', url, data: new KioskLocationPayload(place), timeout: 15000 });
    }

    /** An activity's kiosks running now, for a student's map: { kiosks: [{ id, code, status, location }] }. */
    fetchStandbyKiosks(activityId) {
        return this.fetch('participant.activities.kiosks', activityId);
    }

    /** The kiosks of an activity's organizer (staff): { kiosks: [{ id, code, color, status, location: on its days only }], slot }. */
    fetchKiosks(activityId) {
        return this.fetch('admin.activities.kiosks', activityId);
    }

    /** Kiosk Management: adding, disconnecting and deleting one's own kiosks. */
    addKiosk() {
        return this.sendPostData('admin.kiosks.store');
    }

    /** A kiosk's attendance log, for one activity (its route key; none: the one held today, else the newest). */
    fetchKioskAttendance(kioskId, activity = null) {
        return this.fetch('admin.kiosks.attendance', kioskId, activity ? { activity } : {});
    }

    disconnectKiosk(kioskId) {
        return this.sendPostData('admin.kiosks.disconnect', kioskId);
    }

    deleteKiosk(kioskId) {
        return this.sendDeleteRequest('admin.kiosks.destroy', kioskId);
    }

    /** Organizers: approve an attendance request, or reject it with a reason. */
    approveRequest(requestId) {
        return this.sendPostData('admin.attendance-requests.approve', requestId);
    }

    rejectRequest(requestId, reason) {
        return this.sendPostData('admin.attendance-requests.reject', requestId, { reason });
    }

    /** URL of a captured attendance photo (for <img src>). */
    photoUrl(activityId, attendanceId) {
        return this.url('admin.activities.attendance.photo', [activityId, attendanceId]);
    }
}

export const attendanceService = new AttendanceService();
