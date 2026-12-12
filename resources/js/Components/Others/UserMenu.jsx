import Icon from '@/Components/Others/Icon';
import StatusChip from '@/Components/Others/StatusChip';
import { authService } from '@/Services/Auth/AuthService';
import { Link } from '@inertiajs/react';
import Avatar from '@mui/material/Avatar';
import Box from '@mui/material/Box';
import ButtonBase from '@mui/material/ButtonBase';
import Divider from '@mui/material/Divider';
import IconButton from '@mui/material/IconButton';
import ListItemIcon from '@mui/material/ListItemIcon';
import Menu from '@mui/material/Menu';
import MenuItem from '@mui/material/MenuItem';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/** The picture shown when a user has no profile picture. */
export const DEFAULT_AVATAR = '/images/default-profile.png';

/** Profile picture: the user's photo (avatar_url), or the default profile picture. */
export function UserAvatar({ user, size = 36 }) {
    return (
        <Avatar
            src={user?.avatar_url ?? DEFAULT_AVATAR}
            alt={user?.name ?? 'Profile'}
            sx={{ width: size, height: size, bgcolor: user?.avatar_url ? 'primary.main' : 'transparent', color: 'primary.contrastText' }}
        >
            <Icon name="user" className={size >= 40 ? 'h-6 w-6' : 'h-5 w-5'} />
        </Avatar>
    );
}

/**
 * Account button for the page header (every role); it opens a menu with the user's details,
 * Profile (participants) and Logout.
 * variant: 'icon' = just the profile picture; 'block' = the profile picture in a shaded block (the top bar's right end).
 * The name, email and role are shown in the menu.
 */
export default function UserMenu({ user, variant = 'icon' }) {
    const [anchor, setAnchor] = useState(null);
    const close = () => setAnchor(null);

    return (
        <>
            {variant === 'block' ? (
                <Tooltip title={user.name}>
                    <ButtonBase
                        onClick={(event) => setAnchor(event.currentTarget)}
                        aria-label="Account menu"
                        aria-haspopup="menu"
                        aria-expanded={Boolean(anchor) || undefined}
                        sx={{
                            px: { xs: 1.5, md: 2.5 },
                            bgcolor: 'action.hover',
                            borderLeft: 1,
                            borderColor: 'divider',
                            '&:hover': { bgcolor: 'action.selected' },
                        }}
                    >
                        <UserAvatar user={user} size={40} />
                    </ButtonBase>
                </Tooltip>
            ) : (
                <Tooltip title={user.name}>
                    <IconButton
                        onClick={(event) => setAnchor(event.currentTarget)}
                        aria-label="Account menu"
                        aria-haspopup="menu"
                        aria-expanded={Boolean(anchor) || undefined}
                        sx={{ p: 0.5 }}
                    >
                        <UserAvatar user={user} />
                    </IconButton>
                </Tooltip>
            )}

            <Menu
                anchorEl={anchor}
                open={Boolean(anchor)}
                onClose={close}
                anchorOrigin={{ vertical: 'bottom', horizontal: 'right' }}
                transformOrigin={{ vertical: 'top', horizontal: 'right' }}
                slotProps={{ paper: { sx: { width: 264, mt: 1 } } }}
            >
                <Box sx={{ px: 2, py: 1.5, display: 'flex', alignItems: 'center', gap: 1.5 }}>
                    <UserAvatar user={user} size={44} />
                    <Box sx={{ minWidth: 0 }}>
                        <Typography variant="body2" noWrap sx={{ fontWeight: 600 }}>
                            {user.name}
                        </Typography>
                        <Typography variant="caption" noWrap component="div" sx={{ color: 'text.secondary' }}>
                            {user.email}
                        </Typography>
                        {user.role && <StatusChip label={user.role} tone="primary" sx={{ mt: 0.75, height: 20 }} />}
                    </Box>
                </Box>
                <Divider />
                {user.is_participant && (
                    <MenuItem component={Link} href={route('profile.show')} onClick={close} sx={{ fontSize: '0.875rem' }}>
                        <ListItemIcon>
                            <Icon name="users" className="h-4 w-4" />
                        </ListItemIcon>
                        Profile
                    </MenuItem>
                )}
                {user.is_admin && (
                    <MenuItem component={Link} href={route('admin.account.show')} onClick={close} sx={{ fontSize: '0.875rem' }}>
                        <ListItemIcon>
                            <Icon name="cog" className="h-4 w-4" />
                        </ListItemIcon>
                        Account Settings
                    </MenuItem>
                )}
                <MenuItem
                    onClick={() => {
                        close();
                        authService.logout();
                    }}
                    sx={{ color: 'error.main', fontSize: '0.875rem' }}
                >
                    <ListItemIcon sx={{ color: 'inherit' }}>
                        <Icon name="logout" className="h-4 w-4" />
                    </ListItemIcon>
                    Logout
                </MenuItem>
            </Menu>
        </>
    );
}
