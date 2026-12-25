import Icon from '@/Components/Others/Icon';
import { useNotice } from '@/Providers/NoticeProvider';
import { notificationService } from '@/Services/Notification/NotificationService';
import { Link, router } from '@inertiajs/react';
import Avatar from '@mui/material/Avatar';
import Box from '@mui/material/Box';
import IconButton from '@mui/material/IconButton';
import List from '@mui/material/List';
import ListItemAvatar from '@mui/material/ListItemAvatar';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemText from '@mui/material/ListItemText';
import { alpha } from '@mui/material/styles';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import { useState } from 'react';

/** Icon for each notification type (see App\Support\Notifications). Icons use the main blue; the unread dot is red. */
const typeIcon = {
    'time-in': 'checkCircle',
    'time-out': 'logout',
    upcoming: 'calendar',
    attendance: 'clipboard',
    activity: 'calendar',
    alert: 'warning',
    security: 'lock',
};

/** Shown when a list has nothing in it. */
export function NotificationEmpty({ title, text }) {
    return (
        <Box sx={{ px: 3, py: 5, textAlign: 'center', color: 'text.secondary' }}>
            <Avatar sx={{ mx: 'auto', mb: 1.5, width: 48, height: 48, bgcolor: 'action.hover', color: 'text.secondary' }}>
                <Icon name="bell" className="h-6 w-6" />
            </Avatar>
            <Typography variant="body2" sx={{ fontWeight: 600, color: 'text.primary' }}>
                {title}
            </Typography>
            <Typography variant="caption" component="p">
                {text}
            </Typography>
        </Box>
    );
}

/**
 * After a delete (NotificationService): the bell gets the server's refreshed list, and the notifications page
 * drops the deleted rows. In place, without a page visit.
 */
export function applyDeleted({ deleted = [], notifications }) {
    if (notifications) {
        router.replaceProp('notifications', notifications);
    }
    router.replaceProp('items', (items) => (Array.isArray(items) ? items.filter((item) => !deleted.includes(item.id)) : items));
}

/**
 * Notification rows (bell panel and notifications page). Unread rows are tinted with a red dot; each row has a
 * delete button. items: [{ id, type, title, body, time, time_display, href, read }]; a click marks it read, then onSelect runs.
 */
export default function NotificationList({ list, isUnread, onSelect, dense = true, sx }) {
    const notify = useNotice();
    const [removing, setRemoving] = useState([]);

    /** API call: deletes the notification, then updates the lists in place. */
    const remove = async (item) => {
        setRemoving((ids) => [...ids, item.id]);
        try {
            applyDeleted(await notificationService.remove(item.id));
        } catch (error) {
            notify(error.message || 'The notification could not be deleted.', 'error');
        } finally {
            setRemoving((ids) => ids.filter((id) => id !== item.id));
        }
    };

    return (
        <List disablePadding sx={sx}>
            {list.map((item) => {
                const fresh = isUnread(item);

                return (
                    <Box
                        component="li"
                        key={item.id}
                        sx={{
                            display: 'flex',
                            alignItems: 'flex-start',
                            bgcolor: fresh ? (theme) => alpha(theme.palette.primary.main, 0.08) : 'transparent',
                            borderBottom: 1,
                            borderColor: 'divider',
                            '&:hover .notification-delete, & .notification-delete:focus-visible': { opacity: 1 },
                        }}
                    >
                        <ListItemButton
                            component={item.href ? Link : 'div'}
                            href={item.href ?? undefined}
                            onClick={() => {
                                // opened: read (the notifications table)
                                if (fresh) {
                                    notificationService.markRead(item.id).catch(() => null);
                                }
                                onSelect?.();
                            }}
                            sx={{
                                flex: 1,
                                minWidth: 0,
                                alignItems: 'flex-start',
                                py: dense ? 1.25 : 1.75,
                                pl: dense ? 2 : 3,
                                pr: 1,
                            }}
                        >
                            <ListItemAvatar sx={{ minWidth: 48, mt: 0.25 }}>
                                <Avatar sx={{ width: 36, height: 36, bgcolor: 'primary.main', color: 'primary.contrastText' }}>
                                    <Icon name={typeIcon[item.type] ?? 'bell'} className="h-5 w-5" />
                                </Avatar>
                            </ListItemAvatar>
                            <ListItemText
                                primary={item.title}
                                secondary={
                                    <>
                                        <Box component="span" sx={{ display: 'block' }}>
                                            {item.body}
                                        </Box>
                                        <Box component="span" sx={{ display: 'block', mt: 0.25, fontSize: '0.7rem' }} title={new Date(item.time).toLocaleString()}>
                                            {item.time_display}
                                        </Box>
                                    </>
                                }
                                slotProps={{
                                    primary: { sx: { fontSize: dense ? '0.875rem' : '0.95rem', fontWeight: fresh ? 700 : 500 } },
                                    secondary: { component: 'div', sx: { fontSize: '0.8rem' } },
                                }}
                            />
                            {fresh && <Box sx={{ width: 8, height: 8, borderRadius: '50%', bgcolor: 'error.main', mt: 1, ml: 1, flexShrink: 0 }} aria-label="Unread" />}
                        </ListItemButton>
                        <Tooltip title="Delete">
                            <IconButton
                                className="notification-delete"
                                size="small"
                                aria-label={`Delete notification: ${item.title}`}
                                disabled={removing.includes(item.id)}
                                onClick={() => remove(item)}
                                // faint until the row is hovered (always shown on phones)
                                sx={{ mt: dense ? 1.25 : 1.75, mr: dense ? 1 : 2, opacity: { xs: 1, md: 0.45 }, color: 'text.secondary', '&:hover': { color: 'error.main' } }}
                            >
                                <Icon name="trash" className="h-4 w-4" />
                            </IconButton>
                        </Tooltip>
                    </Box>
                );
            })}
        </List>
    );
}
