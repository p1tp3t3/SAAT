import { attendanceService } from '@/Services/Attendance/AttendanceService';
import { useCallback, useEffect, useState } from 'react';

const POLL = 5000;

/**
 * The kiosks of an activity's organizer, live (staff): their status and, on its days, where they are.
 * Returns { kiosks: null until loaded, slot: the day they are for }.
 */
export default function useKiosks(activityId) {
    const [state, setState] = useState({ kiosks: null, slot: null });

    const refresh = useCallback(
        () =>
            attendanceService.fetchKiosks(activityId).then(
                (data) => setState({ kiosks: data.kiosks, slot: data.slot }),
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

    return state;
}
