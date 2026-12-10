import { createAppTheme } from '@/theme';
import { ThemeProvider } from '@mui/material/styles';
import { useEffect, useMemo, useState } from 'react';

const isDark = () => document.documentElement.classList.contains('dark');

/**
 * Gives every MUI component the SAAT theme and follows the light/dark switch,
 * which toggles the `dark` class on <html> (see ThemeToggle).
 */
export default function AppThemeProvider({ children }) {
    const [mode, setMode] = useState(() => (isDark() ? 'dark' : 'light'));

    useEffect(() => {
        const observer = new MutationObserver(() => setMode(isDark() ? 'dark' : 'light'));
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        return () => observer.disconnect();
    }, []);

    const theme = useMemo(() => createAppTheme(mode), [mode]);

    return <ThemeProvider theme={theme}>{children}</ThemeProvider>;
}
