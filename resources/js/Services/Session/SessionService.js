import Service from '@/Services/Service';

/**
 * Participants' sessions (administrators). Each call resolves with the server's { message }.
 */
export default class SessionService extends Service {
    /** Signs the participant out of every device (refused with 422 when they are not signed in anywhere). */
    revoke(userId) {
        return this.sendDeleteRequest('admin.sessions.destroy', userId);
    }
}

export const sessionService = new SessionService();
