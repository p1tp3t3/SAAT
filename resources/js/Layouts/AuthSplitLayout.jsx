import { LOGO } from '@/Components/Others/BrandLogo';
import LightTheme from '@/Components/Others/LightTheme';
import { usePageMetaHost } from '@/Components/Others/PageMeta';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import MuiLink from '@mui/material/Link';
import Typography from '@mui/material/Typography';
import { ArrowLeft } from 'lucide-react';

/**
 * Sign-in layout (given to the Login page in Layouts/index.jsx), formal and always light: a deep blue
 * panel on the left (the system's name and purpose) and the form on a white panel on the right.
 * The page sets heading, blurb, formTitle and formSubtitle with <PageMeta />.
 */
export default function AuthSplitLayout({ children }) {
    const [meta, setMeta, MetaProvider] = usePageMetaHost();
    const { heading, blurb, formTitle, formSubtitle } = meta;

    return (
        <MetaProvider value={setMeta}>
            <LightTheme>
                <Box sx={{ display: 'flex', minHeight: '100vh', flexDirection: { xs: 'column', md: 'row' } }}>
                    {/* left: the system */}
                    <Box
                        sx={{
                            position: 'relative',
                            flex: { md: '0 0 58%' },
                            minWidth: 0,
                            display: 'flex',
                            flexDirection: 'column',
                            justifyContent: 'space-between',
                            gap: 4,
                            overflow: 'hidden',
                            px: { xs: 3, sm: 6, lg: 8 },
                            pt: { xs: 2, md: 6 },
                            pb: { xs: 6, md: 6 },
                            color: 'common.white',
                            background: 'linear-gradient(160deg, #1e3a8a 0%, #1d4ed8 100%)',
                            // a faint ruled grid, for texture
                            '&::before': {
                                content: '""',
                                position: 'absolute',
                                inset: 0,
                                backgroundImage:
                                    'linear-gradient(rgba(255,255,255,0.05) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,0.05) 1px, transparent 1px)',
                                backgroundSize: '48px 48px',
                                maskImage: 'linear-gradient(180deg, rgba(0,0,0,0.9), rgba(0,0,0,0.2))',
                                pointerEvents: 'none',
                            },
                        }}
                    >
                        {/* watermark: the logo's graphic, turned white and faint */}
                        <Box
                            component="img"
                            src={LOGO.icon}
                            alt=""
                            aria-hidden="true"
                            sx={{
                                position: 'absolute',
                                // centered in the panel
                                left: '50%',
                                top: '50%',
                                width: { xs: '110%', md: '120%' },
                                maxWidth: 'none',
                                filter: 'brightness(0) invert(1)',
                                opacity: 0.07,
                                transform: 'translate(-50%, -50%)',
                                pointerEvents: 'none',
                                userSelect: 'none',
                            }}
                        />

                        {/* keeps the text centered between the top and the copyright line */}
                        <Box aria-hidden="true" sx={{ display: { xs: 'none', md: 'block' }, height: 20 }} />

                        {/* phones and tablets: the way back sits on the banner, out of the form's way */}
                        <Box sx={{ position: 'relative', display: { xs: 'block', md: 'none' } }}>
                            <BackHome sx={{ color: 'rgba(255,255,255,0.85)', '&:hover': { color: 'common.white' } }} />
                        </Box>

                        <Box sx={{ position: 'relative', maxWidth: 480, mx: { xs: 'auto', md: 0 }, textAlign: { xs: 'center', md: 'left' } }}>
                            <Typography sx={{ fontSize: '0.75rem', fontWeight: 600, letterSpacing: '0.16em', textTransform: 'uppercase', opacity: 0.75, mb: { xs: 1.25, md: 2 } }}>
                                School Activity Attendance Tracker
                            </Typography>
                            <Typography
                                component="h1"
                                sx={{
                                    fontWeight: 700,
                                    fontSize: { xs: '1.5rem', sm: '1.875rem', md: '2.25rem' },
                                    lineHeight: 1.2,
                                    mb: { xs: 0, md: 2.5 },
                                    overflowWrap: 'anywhere',
                                    textWrap: 'balance',
                                }}
                            >
                                {heading}
                            </Typography>
                            {/* on phones only the heading shows, so the form is reached without scrolling */}
                            <Box sx={{ display: { xs: 'none', md: 'block' }, width: 48, height: 3, bgcolor: 'rgba(255,255,255,0.6)', borderRadius: 2, mb: 2.5 }} />
                            <Typography sx={{ display: { xs: 'none', md: 'block' }, fontSize: '1rem', lineHeight: 1.75, opacity: 0.85 }}>{blurb}</Typography>
                        </Box>

                        <Typography sx={{ position: 'relative', fontSize: '0.8rem', opacity: 0.6, display: { xs: 'none', md: 'block' } }}>
                            © {new Date().getFullYear()} SAAT. All rights reserved.
                        </Typography>
                    </Box>

                    {/* right: the form */}
                    <Box
                        sx={{
                            position: 'relative',
                            flex: 1,
                            display: 'flex',
                            flexDirection: 'column',
                            bgcolor: 'common.white',
                            px: { xs: 3, sm: 6 },
                            py: { xs: 0, md: 4 },
                            // small screens: a white sheet with rounded top corners over the banner's bottom edge
                            mt: { xs: -3, md: 0 },
                            borderRadius: { xs: '24px 24px 0 0', md: 0 },
                        }}
                    >
                        <Box sx={{ display: { xs: 'none', md: 'flex' }, justifyContent: 'flex-end' }}>
                            <BackHome sx={{ color: 'text.secondary' }} />
                        </Box>

                        <Box sx={{ flex: 1, display: 'flex', alignItems: { xs: 'flex-start', md: 'center' }, justifyContent: 'center', pt: 4, pb: { xs: 5, md: 4 } }}>
                            <Box sx={{ width: '100%', maxWidth: 400 }}>
                                {formTitle && (
                                    <Box sx={{ mb: { xs: 3, md: 4 }, textAlign: 'center' }}>
                                        <Typography
                                            component="h2"
                                            sx={{ fontWeight: 700, fontSize: { xs: '1.375rem', sm: '1.625rem' }, mb: 1, color: '#0f172a', letterSpacing: '-0.01em' }}
                                        >
                                            {formTitle}
                                        </Typography>
                                        <Typography sx={{ color: '#64748b', lineHeight: 1.6 }}>{formSubtitle}</Typography>
                                    </Box>
                                )}
                                {children}
                            </Box>
                        </Box>
                    </Box>
                </Box>
            </LightTheme>
        </MetaProvider>
    );
}

/** The "Back to Home" link (on the banner on small screens, above the form on desktop). */
function BackHome({ sx }) {
    return (
        <MuiLink
            component={Link}
            href={route('home')}
            underline="hover"
            sx={{ display: 'inline-flex', alignItems: 'center', gap: 0.75, fontSize: '0.875rem', fontWeight: 500, ...sx }}
        >
            <ArrowLeft size={16} /> Back to Home
        </MuiLink>
    );
}

/** "Question? Link" line under an auth form. */
export function AuthFooterLink({ question, href, label }) {
    return (
        <Typography variant="body2" align="center" sx={{ mt: 4, color: '#4a5568' }}>
            {question}{' '}
            <MuiLink sx={{ fontWeight: 600 }} component={Link} href={href} underline="hover">
                {label}
            </MuiLink>
        </Typography>
    );
}
