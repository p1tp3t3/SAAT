import BrandLogo from '@/Components/Others/BrandLogo';
import Icon from '@/Components/Others/Icon';
import ThemeToggle from '@/Components/Others/ThemeToggle';
import { Link } from '@inertiajs/react';
import AppBar from '@mui/material/AppBar';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Container from '@mui/material/Container';
import Divider from '@mui/material/Divider';
import Drawer from '@mui/material/Drawer';
import IconButton from '@mui/material/IconButton';
import List from '@mui/material/List';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemText from '@mui/material/ListItemText';
import Toolbar from '@mui/material/Toolbar';
import { useEffect, useState } from 'react';

/** The sections of the landing page, in page order. */
const DEFAULT_LINKS = [
    { label: 'How It Works', href: '#how-it-works' },
    { label: 'Features', href: '#features' },
    { label: 'Roles', href: '#roles' },
    { label: 'FAQ', href: '#faq' },
];

/**
 * Highlights the section in view: the last section whose top has passed just below the bar.
 */
function useActiveSection(links) {
    const [active, setActive] = useState(null);

    useEffect(() => {
        const ids = links.map((link) => link.href.slice(1));
        let frame = null;

        const update = () => {
            frame = null;
            let current = null;
            for (const id of ids) {
                const section = document.getElementById(id);
                if (section && section.getBoundingClientRect().top <= 120) current = id;
            }
            // at the very bottom, the last section counts even if it is short
            if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) current = ids[ids.length - 1];
            setActive(current);
        };
        const onScroll = () => {
            if (frame === null) frame = window.requestAnimationFrame(update);
        };

        update();
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('resize', onScroll);
        return () => {
            window.removeEventListener('scroll', onScroll);
            window.removeEventListener('resize', onScroll);
            if (frame !== null) window.cancelAnimationFrame(frame);
        };
    }, [links]);

    return active;
}

/**
 * Sticky top bar of the landing page: logo, links to the page's sections (a menu on small screens, the section in
 * view highlighted), dark-mode switch, and Dashboard (signed in) or Log In.
 */
export default function LandingNav({ user, links = DEFAULT_LINKS }) {
    const active = useActiveSection(links);
    const [open, setOpen] = useState(false);

    const account = user ? (
        <Button component={Link} href={route('dashboard')} variant="contained">
            Dashboard
        </Button>
    ) : (
        <Button component={Link} href={route('login')} variant="contained">
            Log In
        </Button>
    );

    return (
        <AppBar position="sticky" color="inherit" elevation={2}>
            <Container maxWidth="lg">
                <Toolbar disableGutters sx={{ gap: 2 }}>
                    <Box component={Link} href="/" sx={{ color: 'inherit', textDecoration: 'none', display: 'flex' }}>
                        <BrandLogo size={40} />
                    </Box>

                    {/* section links (desktop) */}
                    <Box component="nav" aria-label="Page sections" sx={{ flex: 1, display: { xs: 'none', md: 'flex' }, justifyContent: 'center', gap: 0.5 }}>
                        {links.map((link) => {
                            const current = active === link.href.slice(1);
                            return (
                                <Button
                                    key={link.href}
                                    href={link.href}
                                    color="inherit"
                                    aria-current={current ? 'location' : undefined}
                                    sx={{
                                        px: 1.75,
                                        fontWeight: 600,
                                        position: 'relative',
                                        color: current ? 'primary.main' : 'text.secondary',
                                        transition: 'color .2s',
                                        '&:hover': { color: 'primary.main', bgcolor: 'action.hover' },
                                        // underline that grows in for the section in view
                                        '&::after': {
                                            content: '""',
                                            position: 'absolute',
                                            left: 14,
                                            right: 14,
                                            bottom: 4,
                                            height: 2,
                                            borderRadius: 1,
                                            bgcolor: 'primary.main',
                                            transform: current ? 'scaleX(1)' : 'scaleX(0)',
                                            transition: 'transform .25s ease',
                                        },
                                    }}
                                >
                                    {link.label}
                                </Button>
                            );
                        })}
                    </Box>

                    <Box sx={{ ml: 'auto', display: 'flex', alignItems: 'center', gap: 1 }}>
                        <ThemeToggle />
                        <Box sx={{ display: { xs: 'none', sm: 'block' } }}>{account}</Box>
                        <IconButton onClick={() => setOpen(true)} aria-label="Open menu" sx={{ display: { xs: 'inline-flex', md: 'none' } }}>
                            <Icon name="menu" className="h-6 w-6" />
                        </IconButton>
                    </Box>
                </Toolbar>
            </Container>

            {/* section links (small screens) */}
            <Drawer anchor="right" open={open} onClose={() => setOpen(false)} slotProps={{ paper: { sx: { width: 280 } } }}>
                <Box sx={{ px: 2, py: 1.5, display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                    <BrandLogo size={32} />
                    <IconButton onClick={() => setOpen(false)} aria-label="Close menu">
                        <Icon name="x" className="h-5 w-5" />
                    </IconButton>
                </Box>
                <Divider />
                <List component="nav" aria-label="Page sections" sx={{ px: 1 }}>
                    {links.map((link) => {
                        const current = active === link.href.slice(1);
                        return (
                            <ListItemButton
                                key={link.href}
                                component="a"
                                href={link.href}
                                onClick={() => setOpen(false)}
                                selected={current}
                                aria-current={current ? 'location' : undefined}
                                sx={{ borderRadius: '8px', mb: 0.5 }}
                            >
                                <ListItemText primary={link.label} slotProps={{ primary: { sx: { fontWeight: 600, color: current ? 'primary.main' : 'text.primary' } } }} />
                            </ListItemButton>
                        );
                    })}
                </List>
                <Box sx={{ px: 2, mt: 'auto', pb: 3, '& .MuiButton-root': { width: '100%' } }}>{account}</Box>
            </Drawer>
        </AppBar>
    );
}
