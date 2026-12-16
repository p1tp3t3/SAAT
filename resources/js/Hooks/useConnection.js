import { useEffect, useState } from 'react';

const EVERY = 5000;

/**
 * The connection, live: 'online', 'offline' (the device has no network) or 'unreachable' (it has one, but the server does not
 * answer). The network is the browser's own signal; the server is asked every 5 seconds (Laravel's /up).
 */
export default function useConnection() {
    const [connection, setConnection] = useState(() => (navigator.onLine ? 'online' : 'offline'));

    useEffect(() => {
        let stopped = false;
        let checking = false;

        const check = async () => {
            if (!navigator.onLine) {
                setConnection('offline');
                return;
            }
            if (checking) {
                return;
            }
            checking = true;
            let reachable = false;
            try {
                reachable = (await fetch('/up', { method: 'HEAD', cache: 'no-store', signal: AbortSignal.timeout(EVERY) })).ok;
            } catch {
                // no answer
            }
            checking = false;
            if (!stopped) {
                setConnection(!navigator.onLine ? 'offline' : reachable ? 'online' : 'unreachable');
            }
        };

        check();
        const timer = setInterval(check, EVERY);
        window.addEventListener('online', check);
        window.addEventListener('offline', check);
        return () => {
            stopped = true;
            clearInterval(timer);
            window.removeEventListener('online', check);
            window.removeEventListener('offline', check);
        };
    }, []);

    return connection;
}
