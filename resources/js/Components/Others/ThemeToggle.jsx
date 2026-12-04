import { MoonIcon, SunIcon } from '@/Components/Others/Icon';
import IconButton from '@mui/material/IconButton';
import Tooltip from '@mui/material/Tooltip';
import { useTheme } from '@mui/material/styles';

export function toggleTheme() {
    const html = document.documentElement;
    html.classList.toggle('dark');
    localStorage.theme = html.classList.contains('dark') ? 'dark' : 'light';
}

/**
 * Light / dark switch. The MUI theme follows it (see AppThemeProvider).
 */
export default function ThemeToggle({ size = 'medium' }) {
    const dark = useTheme().palette.mode === 'dark';

    return (
        <Tooltip title={dark ? 'Light mode' : 'Dark mode'}>
            <IconButton onClick={toggleTheme} size={size} aria-label="Toggle dark mode" sx={{ color: 'text.secondary' }}>
                {dark ? <MoonIcon className="h-6 w-6" /> : <SunIcon className="h-6 w-6" />}
            </IconButton>
        </Tooltip>
    );
}
