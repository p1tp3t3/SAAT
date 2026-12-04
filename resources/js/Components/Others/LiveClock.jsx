import { useEffect, useState } from 'react';

/** Current Manila time and date, updated every second ("3:04:05 PM · Thu, Nov 26, 2026"). */
export function useManilaClock() {
    const [text, setText] = useState('--:--:--');

    useEffect(() => {
        const timeFormat = new Intl.DateTimeFormat('en-US', { hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true, timeZone: 'Asia/Manila' });
        const dateFormat = new Intl.DateTimeFormat('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric', timeZone: 'Asia/Manila' });
        const tick = () => {
            const now = new Date();
            setText(`${timeFormat.format(now)} · ${dateFormat.format(now)}`);
        };

        tick();
        const interval = setInterval(tick, 1000);

        return () => clearInterval(interval);
    }, []);

    return text;
}

/** The clock as text. */
export default function LiveClock(props) {
    return <span {...props}>{useManilaClock()}</span>;
}
