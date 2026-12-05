import { notificationService } from '@/Services/Notification/NotificationService';
import { router } from '@inertiajs/react';
import { useCallback } from 'react';

/**
 * Read state of notifications, from the notifications table (each item's `read`). Shared by the header bell and the
 * notifications page. Returns { isUnread(item), countUnread(items), markAllRead(), markRead(item) }.
 */
export default function useNotificationSeen() {
    const isUnread = useCallback((item) => !item.read, []);
    const countUnread = useCallback((items) => items.filter((item) => !item.read).length, []);

    /** Marks every notification read, then refreshes the bell (and the notifications page). */
    const markAllRead = useCallback(async () => {
        try {
            await notificationService.markAllRead();
        } finally {
            router.reload({ only: route().current('notifications.index') ? ['notifications', 'notificationsUnread', 'items'] : ['notifications', 'notificationsUnread'] });
        }
    }, []);

    /** Marks one read (when it is opened); the page it opens loads the fresh bell. */
    const markRead = useCallback((item) => (item && !item.read ? notificationService.markRead(item.id).catch(() => null) : Promise.resolve()), []);

    return { isUnread, countUnread, markAllRead, markRead };
}
