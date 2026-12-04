import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { useTheme } from '@mui/material/styles';

/**
 * The logo images (transparent). full: the whole logo with "SAAT" and its tagline; icon: just the graphic
 * (cap, calendar, students), for small sizes where the text cannot be read.
 */
export const LOGO = { full: '/images/logo.png', icon: '/images/logo-icon.png' };

/** Below this size (px) the icon is shown instead of the full logo. */
const ICON_BELOW = 72;

/**
 * The SAAT logo on a white rounded square, so it reads on any background (light, dark or blue).
 * size: the square's side in px. variant: 'auto' (the icon when small), 'full' or 'icon'.
 */
export function LogoMark({ size = 40, variant = 'auto', sx }) {
    const kind = variant === 'auto' ? (size < ICON_BELOW ? 'icon' : 'full') : variant;

    return (
        <Box
            sx={[
                {
                    width: size,
                    height: size,
                    flexShrink: 0,
                    p: `${Math.round(size * 0.1)}px`,
                    borderRadius: `${Math.round(size * 0.22)}px`,
                    bgcolor: '#ffffff',
                    border: 1,
                    borderColor: 'rgba(15, 23, 42, 0.08)',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                },
                ...(Array.isArray(sx) ? sx : [sx]),
            ]}
        >
            <Box component="img" src={LOGO[kind]} alt="SAAT" sx={{ width: '100%', height: '100%', display: 'block', objectFit: 'contain' }} />
        </Box>
    );
}

/** The "SAAT" lettering (from the logo): navy on light backgrounds, white with blue accents on dark ones. */
export const WORDMARK = { light: '/images/wordmark.png', dark: '/images/wordmark-dark.png' };

/**
 * The "SAAT" wordmark, in place of the name in text.
 * height: in px. background: what it sits on, 'auto' (follows the light / dark theme), 'light' or 'dark'
 * (e.g. the landing page's dark footer).
 */
export function Wordmark({ height = 22, background = 'auto', sx }) {
    const theme = useTheme();
    const onDark = background === 'auto' ? theme.palette.mode === 'dark' : background === 'dark';

    return (
        <Box
            component="img"
            src={onDark ? WORDMARK.dark : WORDMARK.light}
            alt="SAAT"
            sx={[{ height, width: 'auto', display: 'block', maxWidth: '100%' }, ...(Array.isArray(sx) ? sx : [sx])]}
        />
    );
}

/**
 * The logo with the "SAAT" wordmark and an optional line under it (e.g. "Admin"). background: see Wordmark.
 */
export default function BrandLogo({ caption, size = 40, compact = false, background = 'auto' }) {
    return (
        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5 }}>
            <LogoMark size={size} />
            <Box>
                <Wordmark height={compact ? 16 : 22} background={background} />
                {caption && (
                    <Typography sx={{ color: background === 'dark' ? '#9ca3af' : 'text.secondary', display: 'block', mt: 0.25, lineHeight: 1.2 }} variant="caption">
                        {caption}
                    </Typography>
                )}
            </Box>
        </Box>
    );
}
