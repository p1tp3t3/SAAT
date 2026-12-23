import Service from '@/Services/Service';
import { echo, echoIsConfigured } from '@laravel/echo-react';

/**
 * Generate Report: saving and deleting report filters (each call resolves with the server's { message } and the saved
 * { filter }), and the reports made in the queue (startReport, then reportProgress until it is done).
 */
export default class ReportService extends Service {
    saveFilter(filter) {
        return this.sendPostData('reports.filters.store', {}, filter);
    }

    removeFilter(id) {
        return this.sendDeleteRequest('reports.filters.destroy', id);
    }

    /** Starts a report in the queue (e.g. 'reports.activities.generate', its id): resolves with { export } (its progress). */
    startReport(name, params) {
        return this.sendPostData(name, params);
    }

    /** A queued report's progress (0-100 %), and once done its url and download_url: { export }. */
    reportProgress(id) {
        return this.fetch('reports.exports.show', id);
    }

    /**
     * Calls `callback({ export })` each time one of this user's queued reports moves on (App\Events\ReportProgressEvent
     * over Reverb, on their private channel). Returns the function that stops it (the channel stays: the bell uses it),
     * or null without Echo.
     */
    onReportProgress(userId, callback) {
        if (!echoIsConfigured()) {
            return null;
        }
        try {
            const channel = echo().private(`App.Models.User.${userId}`);
            channel.listen('.report.progress', callback);
            return () => channel.stopListening('.report.progress', callback);
        } catch {
            return null;
        }
    }
}

export const reportService = new ReportService();
