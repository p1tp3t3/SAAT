import Service from '@/Services/Service';

/**
 * Settings (administrators): maintenance mode, the default location, email (SMTP), the administrators' sign-in page and the cache. Each call
 * resolves with the server's { message, ... }; a refused one is a ServiceError (422: errors by field).
 */
export default class SettingsService extends Service {
    /** Maintenance mode: { enabled } (on now / off), or { enabled: true, starts_at, ends_at, reason }. Resolves with { message, maintenance }. */
    maintenance(data) {
        return this.sendPutData('admin.settings.maintenance', {}, data);
    }

    /** The default location: { label, latitude, longitude }. Resolves with { message, defaultLocation }. */
    saveLocation(data) {
        return this.sendPutData('admin.settings.location', {}, data);
    }

    /** Email (SMTP): { username, password (empty: keep it), from_address }. Resolves with { message, mailForm }. */
    saveMail(data) {
        return this.sendPutData('admin.settings.mail', {}, data);
    }

    /** A test email with the saved settings. */
    testMail(to) {
        return this.sendPostData('admin.settings.mail.test', {}, { to }, { timeout: 0 });
    }

    /** The administrators' sign-in page: { current_password, password, password_confirmation }. */
    changeAdminKey(data) {
        return this.sendPutData('admin.settings.admin-login', {}, data);
    }

    clearCache() {
        return this.sendPostData('admin.settings.clear-cache');
    }
}

export const settingsService = new SettingsService();
