import NotificationList, { applyDeleted, NotificationEmpty } from '@/Components/Lists/NotificationList';
import BottomNav from '@/Components/Others/BottomNav';
import Icon from '@/Components/Others/Icon';
import PageHeader from '@/Components/Others/PageHeader';
import PageMeta from '@/Components/Others/PageMeta';
import { useConfirm } from '@/Components/Modals/ConfirmProvider';
import { useNotice } from '@/Components/Others/NoticeProvider';
import { notificationService } from '@/Services/Notification/NotificationService';
import useNotificationSeen from '@/Hooks/useNotificationSeen';
import { usePage } from '@inertiajs/react';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Paper from '@mui/material/Paper';
import Stack from '@mui/material/Stack';
import Tab from '@mui/material/Tab';
import Tabs from '@mui/material/Tabs';
import { useState } from 'react';

/**
 * All notifications of the last `lookbackDays` days (the bell only shows the latest few), with All / Unread tabs.
 */
export default function Index({ items, lookbackDays }) {
    const { auth } = usePage().props;
    const [tab, setTab] = useState('all');
    const { isUnread, countUnread, markAllRead } = useNotificationSeen(auth.user.id);
    const confirm = useConfirm();
    const notify = useNotice();
    const [deleting, setDeleting] = useState(false);

    const deleteAll = async () => {
        const ok = await confirm({
            title: 'Delete all notifications?',
            message: `All ${items.length} notifications will be deleted. New ones will still come in.`,
            confirmLabel: 'Delete all',
            tone: 'danger',
        });
        if (!ok) {
            return;
        }
        // API call: the lists update in place
        setDeleting(true);
        try {
            const data = await notificationService.removeAll();
            applyDeleted(data);
            notify(data.message);
        } catch (error) {
            notify(error.message || 'The notifications could not be deleted.', 'error');
        } finally {
            setDeleting(false);
        }
    };

    const unread = countUnread(items);
    const shown = tab === 'unread' ? items.filter(isUnread) : items;
    // students get the phone bottom tab bar
    const student = auth.user.is_participant && !auth.user.is_admin && !auth.user.is_manager && !auth.user.is_program_head;

    return (
        <>
            <PageMeta title="Notifications" />
            <PageHeader
                title="Notifications"
                subtitle={`${unread ? `${unread} unread · ` : ''}From the last ${lookbackDays} days`}
                action={
                    <Stack direction="row" spacing={1}>
                        <Button variant="outlined" size="small" onClick={() => markAllRead(items)} disabled={!unread} startIcon={<Icon name="check" className="h-4 w-4" />}>
                            Mark all as read
                        </Button>
                        <Button
                            variant="outlined"
                            color="error"
                            size="small"
                            onClick={deleteAll}
                            disabled={!items.length || deleting}
                            startIcon={<Icon name="trash" className="h-4 w-4" />}
                        >
                            Delete all
                        </Button>
                    </Stack>
                }
            />
            <Box sx={{ pb: { xs: student ? 12 : 0, lg: 0 } }}>
                <Paper sx={{ overflow: 'hidden', boxShadow: 2 }}>
                    <Tabs
                        value={tab}
                        onChange={(event, value) => setTab(value)}
                        aria-label="Notification filter"
                        sx={{ px: 1, borderBottom: 1, borderColor: 'divider', '& .MuiTab-root': { textTransform: 'none', fontWeight: 600 } }}
                    >
                        <Tab value="all" label={`All (${items.length})`} />
                        <Tab value="unread" label={`Unread (${unread})`} />
                    </Tabs>
                    {shown.length === 0 ? (
                        tab === 'unread' && items.length ? (
                            <NotificationEmpty title="No unread notifications" text="You have read everything." />
                        ) : (
                            <NotificationEmpty title="No notifications yet" text="Attendance and upcoming activities will show up here." />
                        )
                    ) : (
                        <NotificationList list={shown} isUnread={isUnread} dense={false} sx={{ '& > :last-child': { borderBottom: 0 } }} />
                    )}
                </Paper>
            </Box>
            {student && <BottomNav hideFrom="lg" />}
        </>
    );
}
