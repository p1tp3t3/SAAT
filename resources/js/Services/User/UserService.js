import Service from '@/Services/Service';

/**
 * User accounts (administrators). Each call resolves with the server's { message, ... }.
 */
export default class UserService extends Service {
    /** Turns an account on or off: { message, activate }. A deactivated account cannot sign in. */
    setActive(userId, active) {
        return this.sendPatchData('admin.users.active', userId, { active });
    }
}

export const userService = new UserService();
