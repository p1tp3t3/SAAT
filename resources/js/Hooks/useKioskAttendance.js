import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { outbox } from '@/utils/outbox';
import { useCallback, useEffect, useRef, useState } from 'react';

/** Between two saved entries when sending them: stays under the server's limit of requests a minute. */
const PAUSE = 1500;
const RETRY = 15000;

/** The server's final answer (not an ID of a student, already recorded...): sending it again would not help. */
const refusedForGood = (error) => [409, 422].includes(error.status);

const send = async (entry) => {
    const data = await attendanceService.submitKiosk(entry.submitUrl, entry);
    if (!data?.success) {
        throw new Error('The server did not confirm the attendance.');
    }
    return data;
};

/**
 * Attendance by ID number on the kiosk. submit() sends it; when there is no connection or the server has an error it is saved on
 * this device, and sent by itself once the server can be reached again.
 * Returns { submit, saved: the entries still on this device, dismiss(entry): removes a refused one }.
 */
export default function useKioskAttendance({ activityId, submitUrl, connection }) {
    const [saved, setSaved] = useState([]);
    const sending = useRef(false);

    const refresh = useCallback(() => outbox.all().then(setSaved, () => {}), []);

    useEffect(() => {
        refresh();
        // asks the browser not to clear them when the disk is nearly full
        navigator.storage?.persist?.().catch(() => {});
    }, [refresh]);

    /** Resolves with { message, saved }; rejects with the reason when the server refuses it. */
    const submit = async ({ idNumber, slot, photo }) => {
        const entry = { clientId: crypto.randomUUID(), activityId, submitUrl, idNumber, slot, photo, submittedAt: Date.now() };
        if (connection === 'online') {
            try {
                return { message: (await send(entry)).message, saved: false };
            } catch (error) {
                if (refusedForGood(error)) {
                    throw error;
                }
            }
        }

        try {
            await outbox.save(entry);
        } catch {
            throw new Error('There is no connection and this device could not save the attendance. Please tell the organizer.');
        }
        await refresh();
        return { message: 'Saved on this kiosk. It will be sent when the connection is back.', saved: true };
    };

    const sendSaved = useCallback(async () => {
        if (sending.current) {
            return;
        }
        sending.current = true;
        try {
            for (const entry of (await outbox.all()).filter((item) => !item.refused)) {
                try {
                    // the link of the open kiosk is the newest one for its activity
                    await send(entry.activityId === activityId ? { ...entry, submitUrl } : entry);
                    await outbox.remove(entry.clientId);
                } catch (error) {
                    if (refusedForGood(error)) {
                        await outbox.save({ ...entry, refused: error.message });
                    } else if (!error.status || error.status === 429) {
                        // the connection is gone again, or too many at once: the rest later
                        break;
                    }
                }
                await refresh();
                await new Promise((resolve) => setTimeout(resolve, PAUSE));
            }
        } catch {
            // the browser's storage could not be read: tried again later
        } finally {
            sending.current = false;
            refresh();
        }
    }, [activityId, submitUrl, refresh]);

    useEffect(() => {
        if (connection !== 'online') {
            return undefined;
        }
        sendSaved();
        const timer = setInterval(sendSaved, RETRY);
        return () => clearInterval(timer);
    }, [connection, sendSaved]);

    const dismiss = async (entry) => {
        await outbox.remove(entry.clientId);
        refresh();
    };

    return { submit, saved, dismiss };
}
