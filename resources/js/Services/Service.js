import Payload from '@/Payloads/Payload';
import { echo, echoIsConfigured } from '@laravel/echo-react';
import axios from 'axios';

/**
 * Error thrown by every service call. Carries what the server said.
 * - status: HTTP status (0 when the server could not be reached)
 * - errors: Laravel validation errors ({ field: [messages] }) on a 422
 * - data:   the full response body
 */
export class ServiceError extends Error {
    constructor(message, { status = 0, errors = {}, data = null, cause = null } = {}) {
        super(message);
        this.name = 'ServiceError';
        this.status = status;
        this.errors = errors;
        this.data = data;
        this.cause = cause;
    }

    static from(error, fallback = 'Something went wrong. Please try again.') {
        if (error instanceof ServiceError) {
            return error;
        }

        const response = error?.response;
        const data = response?.data ?? null;
        const body = data && typeof data === 'object' ? data : {};
        const message = body.action_message || body.distance_message || body.message || (response ? fallback : 'Unable to reach the server. Check your connection.');

        return new ServiceError(message, { status: response?.status ?? 0, errors: body.errors ?? {}, data, cause: error });
    }

    /** First validation message for a field (or the first one overall). */
    firstError(field) {
        const list = field ? this.errors[field] : Object.values(this.errors)[0];
        return Array.isArray(list) ? list[0] : list;
    }
}

/**
 * Parent class of every SAAT service (Services/<Area>/<Area>Service.js).
 * Child classes call fetch / sendPostData / sendPutData / sendDeleteRequest / downloadFile with a
 * Laravel route name (Ziggy) and its parameters; responses come back as data, failures as ServiceError.
 *
 *   class AttendanceService extends Service {
 *       fetchLog(activityId) { return this.fetch('admin.activities.attendance.updates', activityId); }
 *   }
 *   export const attendanceService = new AttendanceService();
 */
export default class Service {
    /** One shared axios instance: JSON, Laravel's XSRF cookie, and the AJAX header Laravel looks for. */
    static http = axios.create({
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        withCredentials: true,
        xsrfCookieName: 'XSRF-TOKEN',
        xsrfHeaderName: 'X-XSRF-TOKEN',
    });

    constructor(data = {}) {
        this.data = data;
    }

    /** URL of a named Laravel route. */
    url(name, params = {}) {
        return route(name, params);
    }

    /** Sends a request and returns the response body; throws ServiceError. A Payload (Payloads/) is sent as its body(). */
    async request(config) {
        if (config.data instanceof Payload) {
            config = { ...config, data: config.data.body() };
        }
        try {
            const response = await Service.http.request(config);
            return response.data;
        } catch (error) {
            throw ServiceError.from(error);
        }
    }

    /** GET a route. query: URL query parameters. */
    fetch(name, params = {}, query = {}, config = {}) {
        return this.request({ method: 'get', url: this.url(name, params), params: query, ...config });
    }

    /** POST to a route. data: a plain object, a FormData (for files) or a Payload. */
    sendPostData(name, params = {}, data = {}, config = {}) {
        return this.request({ method: 'post', url: this.url(name, params), data, ...config });
    }

    /** PUT to a route. */
    sendPutData(name, params = {}, data = {}, config = {}) {
        return this.request({ method: 'put', url: this.url(name, params), data, ...config });
    }

    /** PATCH to a route. */
    sendPatchData(name, params = {}, data = {}, config = {}) {
        return this.request({ method: 'patch', url: this.url(name, params), data, ...config });
    }

    /** DELETE a route. */
    sendDeleteRequest(name, params = {}, config = {}) {
        return this.request({ method: 'delete', url: this.url(name, params), ...config });
    }

    /**
     * Downloads a file from a route and saves it in the browser.
     * The file name comes from the server (Content-Disposition) unless `filename` is given.
     */
    async downloadFile(name, params = {}, query = {}, filename = null) {
        let response;
        try {
            response = await Service.http.get(this.url(name, params), { params: query, responseType: 'blob', headers: { Accept: '*/*' } });
        } catch (error) {
            // An error body comes back as a Blob too: read it to get the server's message.
            const blob = error?.response?.data;
            if (blob instanceof Blob) {
                try {
                    error.response.data = JSON.parse(await blob.text());
                } catch {
                    // not JSON
                }
            }
            throw ServiceError.from(error, 'The file could not be downloaded.');
        }

        const disposition = response.headers['content-disposition'] ?? '';
        const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
        const name_ = filename ?? (match ? decodeURIComponent(match[1]) : 'download');

        const href = URL.createObjectURL(response.data);
        const link = document.createElement('a');
        link.href = href;
        link.download = name_;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(href), 1000);

        return name_;
    }

    /**
     * Listens to a broadcast event over Reverb (Laravel Echo, configured in app.jsx with configureEcho).
     * channel: the channel name (a private one, e.g. "activities.<key>", is authorized by routes/channels.php);
     * event: the event name (a broadcastAs name starts with a dot, e.g. ".attendance.recorded").
     * Returns a function that stops listening (call it when the page closes), or null when Echo is not
     * available, so the page can fall back to polling.
     */
    broadcast(channel, event, callback, { private: isPrivate = false } = {}) {
        if (!echoIsConfigured()) {
            console.warn('Echo is not available. Make sure Laravel Echo is set up.');
            return null;
        }

        try {
            const instance = echo();
            const echoChannel = isPrivate ? instance.private(channel) : instance.channel(channel);
            echoChannel.listen(event, callback);

            return () => {
                echoChannel.stopListening(event);
                instance.leave(channel);
            };
        } catch (error) {
            console.warn('Could not listen for live updates.', error);
            return null;
        }
    }
}
