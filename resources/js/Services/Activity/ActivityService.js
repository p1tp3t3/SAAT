import ActivityPayload from '@/Payloads/Activity/ActivityPayload';
import Service from '@/Services/Service';

/** Status changes an activity accepts, and the route of each. */
const STATUS_ROUTES = {
    activate: 'activities.activate',
    'force-start': 'activities.force-start',
    'force-stop': 'activities.force-stop',
    complete: 'activities.complete',
    cancel: 'activities.cancel',
};

/**
 * Activities: the reusable ones (series: create, rename, archive, restore, delete) and their schedules (create, update, delete, status changes).
 * Each call resolves with the server's { message, ... }. The form's values are shaped by ActivityPayload.
 */
export default class ActivityService extends Service {
    /** A new schedule of an activity (data.series: its id): { message, activity: { id } }. It starts as pending. */
    create(data) {
        return this.sendPostData('activities.store', {}, new ActivityPayload(data, { includeStatus: false }));
    }

    update(activityId, data) {
        return this.sendPostData('activities.update', activityId, ActivityPayload.from(data).as('PUT'));
    }

    /** Deletes a schedule (refused when it has attendance records). */
    remove(activityId) {
        return this.sendDeleteRequest('activities.destroy', activityId);
    }

    /** A new activity, only its title: { message, series: { id } }. Its schedules are added with create. */
    createSeries(data) {
        return this.sendPostData('activities.series.store', {}, data);
    }

    /** Changes its title. */
    updateSeries(seriesId, data) {
        return this.sendPutData('activities.series.update', seriesId, data);
    }

    /** Archives a reusable activity that is no longer used, with its schedules. */
    archiveSeries(seriesId) {
        return this.sendPostData('activities.series.archive', seriesId);
    }

    /** Brings an archived activity back, with its schedules. */
    restoreSeries(seriesId) {
        return this.sendPostData('activities.series.restore', seriesId);
    }

    /** Deletes a reusable activity with its schedules (refused when one has attendance records). */
    removeSeries(seriesId) {
        return this.sendDeleteRequest('activities.series.destroy', seriesId);
    }

    /**
     * action: activate | force-start | force-stop | complete | cancel, for one day (date: 'Y-m-d'; each day has
     * its own status). Without a date: the day that applies now (cancel: every day not completed yet).
     */
    changeStatus(activityId, action, date = null) {
        const name = STATUS_ROUTES[action];
        if (!name) {
            throw new Error(`Unknown activity status action: ${action}`);
        }
        return this.sendPostData(name, activityId, date ? { day: date } : {});
    }
}

export const activityService = new ActivityService();
