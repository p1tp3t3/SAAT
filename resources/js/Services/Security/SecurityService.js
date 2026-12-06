import Service from '@/Services/Service';

/**
 * System > Security Monitor (administrators): unlocking sign-in, and blocking / unblocking IP addresses. Each call
 * resolves with the server's { message }; a refused one is a ServiceError (422: errors by field).
 */
export default class SecurityService extends Service {
    /** One security log in full (View details): resolves with { log }. */
    details(id) {
        return this.fetch('admin.security.logs.show', id);
    }

    /** Unlocks sign-in: { type: 'account', email, ip } (an email from an IP) or { type: 'ip', ip }. */
    unlock(data) {
        return this.sendPostData('admin.security.unlock', {}, data);
    }

    /** Blocks an IP address: { ip, duration } (minutes, or 'forever'). */
    block(data) {
        return this.sendPostData('admin.security.block', {}, data);
    }

    unblock(ip) {
        return this.sendDeleteRequest('admin.security.unblock', {}, { data: { ip } });
    }
}

export const securityService = new SecurityService();
