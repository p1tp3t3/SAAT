import NotificationList, { NotificationEmpty } from '@/Components/Lists/NotificationList';
import Icon from '@/Components/Others/Icon';
import useNotificationSeen from '@/Hooks/useNotificationSeen';
import { notificationService } from '@/Services/Notification/NotificationService';
import { Link, router, usePage } from '@inertiajs/react';
import Badge from '@mui/material/Badge';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import IconButton from '@mui/material/IconButton';
import Popover from '@mui/material/Popover';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import { useEffect, useState } from 'react';

/**
 * The header bell: a red badge with the unread count, opening a panel under it with the latest notifications
 * and a "View all notifications" link to the notifications page. Read state is shared with that page. New ones
 * arrive live over Reverb (App\Events\NotificationEvent on the user's private channel).
 */
export default function NotificationMenu() {
    const { auth, notifications = [], notificationsUnread = 0 } = usePage().props;
    const [anchor, setAnchor] = useState(null);
    const [tab, setTab] = useState('all');
    const { isUnread, markAllRead } = useNotificationSeen();

    // live: when something new is notified to this user (Reverb), the bell (and the notifications page) refresh
    useEffect(() => {
        if (!auth?.user?.id) {
            return undefined;
        }
        const stop = notificationService.onNotification(auth.user.id, () =>
            router.reload({ only: route().current('notifications.index') ? ['notifications', 'notificationsUnread', 'items'] : ['notifications', 'notificationsUnread'] }),
        );
        return () => stop?.();
    }, [auth?.user?.id]);

    // every unread one (the bell lists only the latest)
    const unread = notificationsUnread;
    const close = () => setAnchor(null);
    const shown = tab === 'unread' ? notifications.filter(isUnread) : notifications;

    return (
        <>
            <Tooltip title="Notifications">
                <IconButton
                    onClick={(event) => setAnchor(event.currentTarget)}
                    aria-label={unread ? `Notifications, ${unread} unread` : 'Notifications'}
                    aria-haspopup="dialog"
                    aria-expanded={Boolean(anchor) || undefined}
                    sx={{ color: 'text.secondary' }}
                >
                    <Badge badgeContent={unread} color="error" max={9} overlap="circular">
                        <Icon name="bell" className="h-6 w-6" />
                    </Badge>
                </IconButton>
            </Tooltip>

            <Popover
                open={Boolean(anchor)}
                anchorEl={anchor}
                onClose={close}
                anchorOrigin={{ vertical: 'bottom', horizontal: 'right' }}
                transformOrigin={{ vertical: 'top', horizontal: 'right' }}
                slotProps={{ paper: { sx: { width: 360, maxWidth: 'calc(100vw - 24px)', mt: 1, display: 'flex', flexDirection: 'column', maxHeight: 520 } } }}
            >
                <Box sx={{ px: 2, py: 1.5, display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 1 }}>
                    <Box>
                        <Typography variant="subtitle1" sx={{ fontWeight: 700, lineHeight: 1.2 }}>
                            Notifications
                        </Typography>
                        <Typography variant="caption" sx={{ color: 'text.secondary' }}>
                            {unread ? `${unread} unread` : 'You are all caught up'}
                        </Typography>
                    </Box>
                    <Button size="small" onClick={markAllRead} disabled={!unread} startIcon={<Icon name="check" className="h-4 w-4" />}>
                        Mark all as read
                    </Button>
                </Box>
                <Tabs
                    value={tab}
                    onChange={(event, value) => setTab(value)}
                    variant="fullWidth"
                    aria-label="Notification filter"
                    sx={{ minHeight: 40, borderBottom: 1, borderColor: 'divider', '& .MuiTab-root': { minHeight: 40, textTransform: 'none', fontWeight: 600 } }}
                >
                    <Tab value="all" label={`All (${notifications.length})`} />
                    <Tab value="unread" label={`Unread (${unread})`} />
                </Tabs>

                {shown.length === 0 ? (
                    tab === 'unread' && notifications.length ? (
                        <NotificationEmpty title="No unread notifications" text="You have read everything." />
                    ) : (
                        <NotificationEmpty title="No notifications yet" text="Updates and alerts for your account will show up here." />
                    )
                ) : (
                    <NotificationList list={shown} isUnread={isUnread} onSelect={close} sx={{ overflowY: 'auto' }} />
                )}

                <Button
                    component={Link}
                    href={route('notifications.index')}
                    onClick={close}
                    fullWidth
                    endIcon={<Icon name="chevronRight" className="h-4 w-4" />}
                    sx={{ flexShrink: 0, borderRadius: 0, py: 1.25, borderTop: 1, borderColor: 'divider', fontWeight: 600 }}
                >
                    View all notifications
                </Button>
            </Popover>
        </>
    );
}
