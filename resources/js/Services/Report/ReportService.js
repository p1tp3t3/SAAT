import Service from '@/Services/Service';

/**
 * Generate Report (activity organizers and program heads): saving and deleting report filters. Each call resolves
 * with the server's { message } (and the saved { filter }).
 */
export default class ReportService extends Service {
    saveFilter(filter) {
        return this.sendPostData('reports.filters.store', {}, filter);
    }

    removeFilter(id) {
        return this.sendDeleteRequest('reports.filters.destroy', id);
    }
}

export const reportService = new ReportService();
