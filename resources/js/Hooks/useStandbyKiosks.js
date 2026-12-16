import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { useEffect, useState } from 'react';

const POLL = 30000;

/** A student's map: the activity's kiosks running now, and where they are. [{ id, code, status, location }] */
export default function useStandbyKiosks(activityId) {
    const [kiosks, setKiosks] = useState([]);

    useEffect(() => {
        setKiosks([]);
        if (!activityId) {
            return undefined;
        }
        let stopped = false;
        const refresh = () =>
            attendanceService.fetchStandbyKiosks(activityId).then(
                (data) => !stopped && setKiosks(data.kiosks),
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

    return kiosks;
}
