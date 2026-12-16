import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { useCallback, useEffect, useState } from 'react';

const POLL = 5000;

/**
 * An activity's kiosks, live (staff): their status, and their QR codes, which change after each student who submits.
 * Returns { kiosks: null until loaded, over: its activity is over, slot: the day the codes are for, refresh }.
 */
export default function useKiosks(activityId) {
    const [state, setState] = useState({ kiosks: null, over: false, slot: null });

    const refresh = useCallback(
        () =>
            attendanceService.fetchKiosks(activityId).then(
                (data) => setState({ kiosks: data.kiosks, over: data.closed, slot: data.slot }),
                // (what is shown stays; nothing yet: as without kiosks)
                () => setState((current) => ({ ...current, kiosks: current.kiosks ?? [] })),
            ),
        [activityId],
    );

    useEffect(() => {
        refresh();
        const timer = setInterval(() => document.visibilityState === 'visible' && refresh(), POLL);
        return () => clearInterval(timer);
    }, [refresh]);

    return { ...state, refresh };
}
