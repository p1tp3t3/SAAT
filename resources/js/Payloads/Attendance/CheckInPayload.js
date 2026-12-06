import Payload from '@/Payloads/Payload';

/**
 * A student's check-in (ScanAttendanceRequest): who, the scanned QR code, the location, and with the record (not
 * the preflight check) the half-body photo and their confirmation that they are at the activity. Always multipart.
 *
 *   attendanceService.checkInPreflight(activityId, { userId, code, location })
 *   attendanceService.checkIn(activityId, { userId, code, location, photo, agreed: true })
 *
 * data: { userId, code, location: { latitude, longitude, accuracy } | null, photo: Blob | null, preflight, agreed }
 */
export default class CheckInPayload extends Payload {
    static multipart = true;

    toObject() {
        const { userId, code = null, location = null, photo = null, preflight = false, agreed = false } = this.data;

        return {
            user_id: userId,
            preflight: Boolean(preflight),
            source: code ? 'qr' : 'manual',
            qr_code: code || undefined,
            latitude: location?.latitude,
            longitude: location?.longitude,
            accuracy: location?.accuracy,
            face_photo: photo ? Payload.file(photo, 'attendance.jpg') : undefined,
            agreed: agreed ? true : undefined,
        };
    }
}
