import Service from '@/Services/Service';

/**
 * Session actions for the signed-in user.
 */
export default class AuthService extends Service {
    /**
     * Signs in: { email, password, remember }. Resolves with { message, redirect }; a refused sign-in is a
     * ServiceError (422: errors). adminKey: on the administrators' sign-in page (/admin/login/{key}).
     */
    login(data, adminKey = null) {
        return adminKey ? this.sendPostData('admin.login.store', { password: adminKey }, data) : this.sendPostData('login', {}, data);
    }

    /** Signs out, then goes to the landing page. */
    async logout(redirectTo = '/') {
        try {
            await this.sendPostData('logout');
        } finally {
            // Full page load: drops every page's state and the old CSRF token.
            window.location.href = redirectTo;
        }
    }

    /** Sends the email verification link again. */
    resendVerification() {
        return this.sendPostData('verification.send');
    }
}

export const authService = new AuthService();
