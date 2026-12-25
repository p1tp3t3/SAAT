import BrandLogo from '@/Components/Others/BrandLogo';
import ThemeToggle from '@/Components/Others/ThemeToggle';
import { Link, usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Paper from '@mui/material/Paper';

/**
 * Guest layout (given to the password / verification pages in Layouts/index.jsx): a centered card.
 * The page sets its title with <PageMeta />.
 */
export default function GuestLayout({ children }) {
    // signed in (account setup, confirm password, verify email): no way back to the landing page
    const signedIn = Boolean(usePage().props.auth?.user);

    return (
        // clip, not hidden: hidden would stop the header from sticking
        <Box sx={{ minHeight: '100vh', bgcolor: 'background.default', position: 'relative', overflow: 'clip' }}>
            {/* stays at the top while the page scrolls */}
            <Paper square elevation={1} component="nav" sx={{ position: 'sticky', top: 0, zIndex: 'appBar', borderBottom: 1, borderColor: 'divider' }}>
                <Box sx={{ mx: 'auto', maxWidth: 1280, px: { xs: 2, sm: 3, lg: 4 }, height: 64, display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                    <Box component={Link} href="/" sx={{ color: 'inherit', textDecoration: 'none' }}>
                        <BrandLogo size={32} compact />
                    </Box>
                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 1 }}>
                        {!signedIn && (
                            <Button component={Link} href="/" color="inherit" size="small" sx={{ color: 'text.secondary' }}>
                                Back to Home
                            </Button>
                        )}
                        <ThemeToggle />
                    </Box>
                </Box>
            </Paper>

            <Box sx={{ display: 'flex', justifyContent: 'center', px: 2, py: { xs: 6, sm: 10 } }}>
                <Paper sx={{ width: '100%', maxWidth: 448, p: { xs: 3, sm: 4 }, boxShadow: 4 }}>{children}</Paper>
            </Box>

            <Box
                className="animate-blob"
                sx={{ position: 'fixed', right: 0, top: 0, zIndex: -1, width: 384, height: 384, borderRadius: '50%', bgcolor: '#60a5fa', filter: 'blur(64px)', opacity: 0.3 }}
            />
        </Box>
    );
}
