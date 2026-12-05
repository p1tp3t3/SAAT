import Service from '@/Services/Service';

/**
 * Notifications API: live updates (Reverb), and deleting them (one, or all). Each call resolves with the server's
 * { message, deleted: [ids], notifications: [the bell's refreshed list] }.
 */
export default class NotificationService extends Service {
    /**
     * Calls `callback({ title, body })` when something new is notified to this user (App\Events\NotificationEvent
     * over Reverb, on their private channel). Returns the function that stops it, or null without Echo.
     */
    onNotification(userId, callback) {
        return this.broadcast(`App.Models.User.${userId}`, '.notification.created', callback, { private: true });
    }

    /** Marks every notification of the user as read. */
    markAllRead() {
        return this.sendPostData('notifications.read-all');
    }

    /** Marks one notification as read. */
    markRead(id) {
        return this.sendPostData('notifications.read', id);
    }

    /** Deletes one notification for the signed-in user (it does not come back). */
    remove(id) {
        return this.sendDeleteRequest('notifications.destroy', id);
    }

    /** Deletes every notification the user has now (new ones still come in). */
    removeAll() {
        return this.sendDeleteRequest('notifications.clear');
    }
}

export const notificationService = new NotificationService();
