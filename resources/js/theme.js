import { createTheme } from '@mui/material/styles';

/**
 * SAAT's MUI theme: matches the Tailwind look (Poppins, blue-600 primary,
 * gray surfaces, rounded corners) in light and dark mode.
 */
const gray = {
    50: '#f9fafb',
    100: '#f3f4f6',
    200: '#e5e7eb',
    300: '#d1d5db',
    400: '#9ca3af',
    500: '#6b7280',
    600: '#4b5563',
    700: '#374151',
    800: '#1f2937',
    900: '#111827',
};

/** Light mode: the deep Tailwind 600 shades, white text on them. */
const lightColors = {
    primary: { main: '#2563eb', dark: '#1d4ed8', light: '#60a5fa', contrastText: '#ffffff' },
    secondary: { main: '#1d4ed8', dark: '#1e40af', light: '#3b82f6', contrastText: '#ffffff' },
    success: { main: '#16a34a', dark: '#15803d', light: '#4ade80', contrastText: '#ffffff' },
    warning: { main: '#d97706', dark: '#b45309', light: '#fbbf24', contrastText: '#ffffff' },
    error: { main: '#dc2626', dark: '#b91c1c', light: '#f87171', contrastText: '#ffffff' },
    info: { main: '#0284c7', dark: '#0369a1', light: '#38bdf8', contrastText: '#ffffff' },
};

/**
 * Dark mode (as MUI's dark palette does): lighter, softer 400 shades, so text, icons, links and outlines in these
 * colours are easy to read on the dark gray instead of deep saturated blue on near-black. Filled (contained)
 * buttons keep the deeper `dark` shade with white text (see MuiButton below).
 */
const darkColors = {
    primary: { main: '#60a5fa', dark: '#2563eb', light: '#93c5fd', contrastText: gray[900] },
    secondary: { main: '#93c5fd', dark: '#1d4ed8', light: '#bfdbfe', contrastText: gray[900] },
    success: { main: '#4ade80', dark: '#16a34a', light: '#86efac', contrastText: gray[900] },
    warning: { main: '#fbbf24', dark: '#d97706', light: '#fcd34d', contrastText: gray[900] },
    error: { main: '#f87171', dark: '#dc2626', light: '#fca5a5', contrastText: gray[900] },
    info: { main: '#38bdf8', dark: '#0284c7', light: '#7dd3fc', contrastText: gray[900] },
};

const COLORS = ['primary', 'secondary', 'success', 'warning', 'error', 'info'];

export function createAppTheme(mode = 'light') {
    const dark = mode === 'dark';
    const colors = dark ? darkColors : lightColors;

    return createTheme({
        palette: {
            mode,
            ...colors,
            grey: gray,
            background: dark ? { default: gray[900], paper: gray[800] } : { default: gray[50], paper: '#ffffff' },
            // off-white rather than pure white: less glare on the dark gray
            text: dark ? { primary: gray[100], secondary: gray[400] } : { primary: gray[900], secondary: gray[600] },
            divider: dark ? gray[700] : gray[200],
        },
        shape: { borderRadius: 8 },
        typography: {
            fontFamily: '"Poppins", ui-sans-serif, system-ui, sans-serif',
            // A compact scale: headings no bigger than they need to be, 15px body text.
            h1: { fontSize: '1.75rem', fontWeight: 700 },
            h2: { fontSize: '1.5rem', fontWeight: 700 },
            h3: { fontSize: '1.25rem', fontWeight: 700 },
            h4: { fontSize: '1.125rem', fontWeight: 700 },
            h5: { fontSize: '1.05rem', fontWeight: 600 },
            h6: { fontSize: '1rem', fontWeight: 600 },
            subtitle1: { fontSize: '0.9375rem' },
            body1: { fontSize: '0.9375rem' },
            body2: { fontSize: '0.875rem' },
            button: { textTransform: 'none', fontWeight: 600 },
        },
        components: {
            MuiButton: {
                defaultProps: { disableElevation: true },
                styleOverrides: {
                    root: { borderRadius: 8, paddingInline: 20 },
                    sizeSmall: { paddingInline: 12 },
                    // dark mode: filled buttons in the deeper shade with white text (the light `main` is for text)
                    ...(dark && {
                        contained: Object.fromEntries(
                            COLORS.map((color) => [
                                `&.MuiButton-color${color[0].toUpperCase()}${color.slice(1)}:not(.Mui-disabled)`,
                                { backgroundColor: darkColors[color].dark, color: '#ffffff', '&:hover': { backgroundColor: lightColors[color].dark } },
                            ]),
                        ),
                    }),
                },
            },
            MuiPaper: {
                styleOverrides: { root: { backgroundImage: 'none' }, rounded: { borderRadius: 5 } },
            },
            MuiDialog: {
                styleOverrides: { paper: { borderRadius: 5 } },
            },
            MuiDialogTitle: {
                styleOverrides: { root: { fontWeight: 700, fontSize: '1.125rem' } },
            },
            MuiDialogActions: {
                styleOverrides: {
                    root: {
                        padding: '16px 24px',
                        gap: 8,
                        borderTop: `1px solid ${dark ? gray[700] : gray[200]}`,
                        backgroundColor: dark ? 'rgba(17,24,39,0.4)' : gray[50],
                    },
                },
            },
            MuiOutlinedInput: {
                styleOverrides: {
                    root: {
                        backgroundColor: dark ? gray[700] : '#ffffff',
                        transition: 'background-color 0.2s, opacity 0.2s',
                        // Disabled (e.g. while the form saves): muted fill, dashed border, no pointer.
                        '&.Mui-disabled': { backgroundColor: dark ? gray[800] : gray[100], cursor: 'not-allowed' },
                        '&.Mui-disabled .MuiOutlinedInput-notchedOutline': { borderStyle: 'dashed', borderColor: dark ? gray[600] : gray[300] },
                        '&.Mui-disabled .MuiInputBase-input, &.Mui-disabled .MuiSelect-select': {
                            cursor: 'not-allowed',
                            color: dark ? gray[400] : gray[500],
                            WebkitTextFillColor: dark ? gray[400] : gray[500],
                        },
                    },
                    notchedOutline: { borderColor: dark ? gray[600] : gray[300] },
                },
            },
            MuiInputBase: {
                styleOverrides: { input: { fontSize: '0.875rem' } },
            },
            // Standalone labels (above radio groups, the map picker...) are bold.
            MuiFormLabel: {
                styleOverrides: { root: { fontWeight: 600, fontSize: '0.875rem', color: dark ? gray[100] : gray[900] } },
            },
            // Labels inside text fields / selects float like normal MUI labels: regular weight, muted until focused.
            MuiInputLabel: {
                styleOverrides: {
                    root: {
                        fontWeight: 400,
                        color: dark ? gray[400] : gray[600],
                        '&.Mui-focused': { color: colors.primary.main },
                        '&.Mui-error': { color: colors.error.main },
                    },
                },
            },
            MuiTableCell: {
                styleOverrides: {
                    root: { borderColor: dark ? gray[700] : gray[200], fontSize: '0.875rem' },
                    head: {
                        fontWeight: 600,
                        fontSize: '0.75rem',
                        textTransform: 'uppercase',
                        letterSpacing: '0.05em',
                        color: dark ? gray[300] : gray[600],
                        backgroundColor: dark ? gray[700] : gray[50],
                    },
                },
            },
            MuiTableRow: {
                styleOverrides: { root: { '&.MuiTableRow-hover:hover': { backgroundColor: dark ? 'rgba(55,65,81,0.5)' : gray[50] } } },
            },
            MuiChip: {
                styleOverrides: { root: { fontWeight: 600 } },
            },
            MuiAlert: {
                styleOverrides: { root: { borderRadius: 5 } },
            },
            MuiTooltip: {
                defaultProps: { arrow: true },
            },
        },
    });
}
