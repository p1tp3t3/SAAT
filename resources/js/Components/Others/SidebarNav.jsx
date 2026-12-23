import { LogoMark, Wordmark } from '@/Components/Others/BrandLogo';
import Icon from '@/Components/Others/Icon';
import { Link } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Collapse from '@mui/material/Collapse';
import IconButton from '@mui/material/IconButton';
import List from '@mui/material/List';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemIcon from '@mui/material/ListItemIcon';
import ListItemText from '@mui/material/ListItemText';
import Typography from '@mui/material/Typography';
import { alpha } from '@mui/material/styles';
import { useEffect, useState } from 'react';

export const RAIL_WIDTH = 72;
export const SIDEBAR_WIDTH = 256;

/** Labels that fade in when the rail opens (see `hoverExpand`). */
const LABEL = 'sidebar-label';
/** Sub-menus: hidden while the rail is closed (they have no icons). */
const SUB = 'sidebar-sub';

const itemSx = (theme) => ({
    borderRadius: 2,
    flex: '0 0 auto', // ListItemButton grows by default; keep each item its own height
    px: '14px',
    py: 0.75,
    color: 'text.secondary',
    '&.Mui-selected': {
        color: theme.palette.mode === 'dark' ? theme.palette.primary.light : theme.palette.primary.dark,
        bgcolor: alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.25 : 0.1),
    },
    '&.Mui-selected:hover': { bgcolor: alpha(theme.palette.primary.main, theme.palette.mode === 'dark' ? 0.3 : 0.15) },
});

const labelProps = { primary: { sx: { fontWeight: 500, fontSize: '0.95rem' } } };

/** A menu item that opens its sub-menu. Only one is open at a time (SidebarNav keeps which). */
function NavGroup({ item, open, onToggle }) {
    const active = item.children.some((child) => child.active);

    return (
        <>
            <ListItemButton
                onClick={onToggle}
                aria-label={item.label}
                aria-expanded={open}
                sx={(theme) => ({
                    ...itemSx(theme),
                    // the group holds the current page: coloured text, no fill (the page itself is filled)
                    ...(active && { color: theme.palette.mode === 'dark' ? theme.palette.primary.light : theme.palette.primary.dark }),
                })}
            >
                <ListItemIcon sx={{ minWidth: 36, color: 'inherit' }}>
                    <Icon name={item.icon} className="h-5 w-5" />
                </ListItemIcon>
                <ListItemText className={LABEL} primary={item.label} slotProps={labelProps} />
                <Box className={LABEL} sx={{ display: 'flex', transition: 'transform .2s', transform: open ? 'rotate(180deg)' : 'none' }}>
                    <Icon name="chevronDown" className="h-4 w-4" />
                </Box>
            </ListItemButton>
            <Collapse in={open} timeout="auto" unmountOnExit className={SUB}>
                <List disablePadding sx={{ display: 'flex', flexDirection: 'column', gap: 0.25, mt: 0.25, ml: '31px', pl: 1, borderLeft: 1, borderColor: 'divider' }}>
                    {item.children.map((child) => (
                        <ListItemButton key={child.key} component={Link} href={child.href} selected={child.active} sx={(theme) => ({ ...itemSx(theme), py: 0.5, px: 1.5 })}>
                            <ListItemText className={LABEL} primary={child.label} slotProps={{ primary: { sx: { fontWeight: 500, fontSize: '0.875rem' } } }} />
                        </ListItemButton>
                    ))}
                </List>
            </Collapse>
        </>
    );
}

/**
 * The sidebar (white): logo on top, then the menu.
 * items: [{ key, label, icon, href, active }], or [{ key, label, icon, children: [{ key, label, href, active }] }] for a
 * menu item with a sub-menu; home: { url }; caption: line under "SAAT" (the role).
 * hoverExpand: a 72px icon rail that widens over the page on hover / keyboard focus (desktop);
 * otherwise always open (the phone drawer, or pinned open on a desktop).
 * onToggleLayout (desktop): the button beside the logo that keeps the sidebar open (pushing the page) or makes it the rail again.
 */
export default function SidebarNav({ items, home, caption, hoverExpand = false, onToggleLayout }) {
    // one sub-menu open at a time (an accordion): the current page's group to start with, and again after each visit
    const activeGroup = items.find((item) => item.children?.some((child) => child.active))?.key ?? null;
    const [openGroup, setOpenGroup] = useState(activeGroup);
    useEffect(() => setOpenGroup(activeGroup), [activeGroup]);

    return (
        <Box
            component="nav"
            aria-label="Main menu"
            sx={{
                height: '100%',
                width: hoverExpand ? RAIL_WIDTH : SIDEBAR_WIDTH,
                display: 'flex',
                flexDirection: 'column',
                overflowX: 'hidden',
                bgcolor: 'background.paper',
                color: 'text.primary',
                borderRight: 1,
                borderColor: 'divider',
                [`& .${LABEL}`]: { opacity: hoverExpand ? 0 : 1, transition: 'opacity .15s', whiteSpace: 'nowrap' },
                ...(hoverExpand && {
                    transition: 'width .2s ease, box-shadow .2s ease',
                    [`& .${SUB}`]: { display: 'none' },
                    '&:hover, &:focus-within': { width: SIDEBAR_WIDTH, boxShadow: 8 },
                    [`&:hover .${LABEL}, &:focus-within .${LABEL}`]: { opacity: 1 },
                    [`&:hover .${SUB}, &:focus-within .${SUB}`]: { display: 'block' },
                }),
            }}
        >
            {/* Logo (the mark stays centred in the rail), and the layout toggle beside it */}
            <Box sx={{ height: 64, flexShrink: 0, display: 'flex', alignItems: 'center', pr: 1 }}>
                <Box
                    component={Link}
                    href={home.url}
                    sx={{ flex: 1, minWidth: 0, height: '100%', display: 'flex', alignItems: 'center', gap: 1.5, px: '16px', color: 'inherit', textDecoration: 'none' }}
                >
                    <LogoMark size={40} />
                    <Box className={LABEL} sx={{ minWidth: 0 }}>
                        <Wordmark height={20} />
                        {caption && (
                            <Typography variant="caption" sx={{ color: 'text.secondary', display: 'block', mt: 0.25, lineHeight: 1.2 }}>
                                {caption}
                            </Typography>
                        )}
                    </Box>
                </Box>
                {onToggleLayout && (
                    <IconButton
                        className={LABEL}
                        size="small"
                        onClick={onToggleLayout}
                        aria-label={hoverExpand ? 'Keep the menu open' : 'Collapse the menu'}
                        title={hoverExpand ? 'Keep the menu open' : 'Collapse the menu'}
                        sx={{ color: 'text.secondary', border: 1, borderColor: 'divider' }}
                    >
                        <Icon name={hoverExpand ? 'chevronRight' : 'chevronLeft'} className="h-4 w-4" />
                    </IconButton>
                )}
            </Box>

            <List sx={{ flex: 1, overflowY: 'auto', overflowX: 'hidden', display: 'flex', flexDirection: 'column', gap: 0.25, px: '12px', py: 1.5 }}>
                {items.map((item) =>
                    item.children ? (
                        <NavGroup key={item.key} item={item} open={openGroup === item.key} onToggle={() => setOpenGroup((key) => (key === item.key ? null : item.key))} />
                    ) : (
                        <ListItemButton key={item.key} component={Link} href={item.href} selected={item.active} aria-label={item.label} sx={itemSx}>
                            <ListItemIcon sx={{ minWidth: 36, color: 'inherit' }}>
                                <Icon name={item.icon} className="h-5 w-5" />
                            </ListItemIcon>
                            <ListItemText className={LABEL} primary={item.label} slotProps={labelProps} />
                        </ListItemButton>
                    ),
                )}
            </List>
        </Box>
    );
}
