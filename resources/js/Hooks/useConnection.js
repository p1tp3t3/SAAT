import { useCallback, useEffect, useState } from 'react';

/**
 * The connection, live: 'online', 'offline' (the device has no network: the browser's own signal) or 'unreachable' (it has one, but
 * the server does not answer). Nothing is sent to find out: the page tells how its own requests went, with answered(error or nothing).
 * Returns { connection, answered }.
 */
export default function useConnection() {
    const [network, setNetwork] = useState(() => navigator.onLine);
    const [reachable, setReachable] = useState(true);

    useEffect(() => {
        const update = () => setNetwork(navigator.onLine);
        window.addEventListener('online', update);
        window.addEventListener('offline', update);
        return () => {
            window.removeEventListener('online', update);
            window.removeEventListener('offline', update);
        };
    }, []);

    // (a refusal, e.g. 409, is an answer too)
    const answered = useCallback((error) => setReachable(!error || (Boolean(error.status) && error.status < 500)), []);

    return { connection: !network ? 'offline' : reachable ? 'online' : 'unreachable', answered };
}
