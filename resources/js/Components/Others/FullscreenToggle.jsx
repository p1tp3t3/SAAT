import Icon from '@/Components/Others/Icon';
import IconButton from '@mui/material/IconButton';
import Tooltip from '@mui/material/Tooltip';
import { useEffect, useState } from 'react';

/** Header button that puts the whole app in (or out of) the browser's fullscreen mode. */
export default function FullscreenToggle({ sx }) {
    const [on, setOn] = useState(false);

    useEffect(() => {
        const onChange = () => setOn(Boolean(document.fullscreenElement));
        document.addEventListener('fullscreenchange', onChange);
        return () => document.removeEventListener('fullscreenchange', onChange);
    }, []);

    if (typeof document !== 'undefined' && !document.documentElement.requestFullscreen) {
        return null; // e.g. iPhone Safari
    }

    const toggle = () => (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()).catch(() => {});

    return (
        <Tooltip title={on ? 'Exit fullscreen' : 'Fullscreen'}>
            <IconButton onClick={toggle} aria-label={on ? 'Exit fullscreen' : 'Fullscreen'} aria-pressed={on} sx={{ color: 'text.secondary', ...sx }}>
                <Icon name={on ? 'minimize' : 'maximize'} className="h-6 w-6" />
            </IconButton>
        </Tooltip>
    );
}
