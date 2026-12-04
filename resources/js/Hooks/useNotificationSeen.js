import { useCallback, useEffect, useState } from 'react';

/** Read state of notifications: the time of the last "Mark all as read", per user, in this browser. */
const seenKey = (userId) => `ct.notifications.seen.${userId}`;
const EVENT = 'ct:notifications-seen';

function readSeen(userId) {
    try {
        return Number(window.localStorage.getItem(seenKey(userId))) || 0;
    } catch {
        return 0;
    }
}

/**
 * Shared by the header bell and the notifications page, so marking read in one updates the other.
 * Returns { isUnread(item), countUnread(items), markAllRead(items) }.
 */
export default function useNotificationSeen(userId) {
    const [seen, setSeen] = useState(() => readSeen(userId));

    useEffect(() => {
        setSeen(readSeen(userId));
        const sync = () => setSeen(readSeen(userId));
        window.addEventListener(EVENT, sync);
        window.addEventListener('storage', sync); // other tabs
        return () => {
            window.removeEventListener(EVENT, sync);
            window.removeEventListener('storage', sync);
        };
    }, [userId]);

    const isUnread = useCallback((item) => new Date(item.time).getTime() > seen, [seen]);
    const countUnread = useCallback((items) => items.filter(isUnread).length, [isUnread]);

    const markAllRead = useCallback(
        (items) => {
            const latest = Math.max(Date.now(), ...items.map((item) => new Date(item.time).getTime()));
            try {
                window.localStorage.setItem(seenKey(userId), String(latest));
            } catch {
                // storage blocked (private mode): only this view remembers
            }
            setSeen(latest);
            window.dispatchEvent(new Event(EVENT));
        },
        [userId],
    );

    return { isUnread, countUnread, markAllRead };
}
