import Service from '@/Services/Service';

/**
 * Notifications API: deleting them (one, or all). Each call resolves with the server's
 * { message, deleted: [ids], notifications: [the bell's refreshed list] }.
 */
export default class NotificationService extends Service {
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
