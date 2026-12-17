import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { useEffect, useState } from 'react';

const POLL = 30000;
const NONE = { kiosks: [], timeOutAt: null };

/**
 * A student's map: { kiosks: the activity's kiosks running now and where they are [{ id, code, color, status, location }],
 * timeOutAt: the code of the kiosk they timed in at and have to Time Out at, or null }.
 */
export default function useStandbyKiosks(activityId) {
    const [state, setState] = useState(NONE);

    useEffect(() => {
        setState(NONE);
        if (!activityId) {
            return undefined;
        }
        let stopped = false;
        const refresh = () =>
            attendanceService.fetchStandbyKiosks(activityId).then(
                (data) => !stopped && setState({ kiosks: data.kiosks, timeOutAt: data.time_out_at }),
                // (what is shown stays)
                () => {},
            );
        refresh();
        const timer = setInterval(() => document.visibilityState === 'visible' && refresh(), POLL);
        return () => {
            stopped = true;
            clearInterval(timer);
        };
    }, [activityId]);

    return state;
}
