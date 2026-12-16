import Payload from '@/Payloads/Payload';

/**
 * Attendance by ID number at the kiosk (KioskAttendanceRequest). Says how long ago it was submitted, not when: the kiosk's
 * clock can be wrong.
 */
export default class KioskAttendancePayload extends Payload {
    static multipart = true;

    toObject() {
        const { clientId, idNumber, slot, photo, submittedAt } = this.data;

        return {
            client_id: clientId,
            id_number: idNumber,
            slot,
            age_seconds: Math.max(0, Math.round((Date.now() - submittedAt) / 1000)),
            face_photo: Payload.file(photo, 'attendance.jpg'),
            agreed: true,
        };
    }
}
