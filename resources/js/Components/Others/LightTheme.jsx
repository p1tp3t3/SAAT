import { createAppTheme } from '@/theme';
import { ThemeProvider } from '@mui/material/styles';

const lightTheme = createAppTheme('light');

/**
 * Keeps MUI components light inside pages that are always light (sign-in screens),
 * whatever the dark-mode switch says.
 */
export default function LightTheme({ children }) {
    return <ThemeProvider theme={lightTheme}>{children}</ThemeProvider>;
}
