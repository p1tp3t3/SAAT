import ActivityPayload from '@/Payloads/Activity/ActivityPayload';
import Service from '@/Services/Service';

/** Status changes an activity accepts, and the route of each. */
const STATUS_ROUTES = {
    activate: 'admin.activities.activate',
    'force-start': 'admin.activities.force-start',
    'force-stop': 'admin.activities.force-stop',
    complete: 'admin.activities.complete',
    cancel: 'admin.activities.cancel',
};

/**
 * Activities: create, update, delete, status changes and the attendance QR code.
 * Each call resolves with the server's { message, ... }. The form's values are shaped by ActivityPayload.
 */
export default class ActivityService extends Service {
    /** Resolves with { message, activity: { id } }. New activities start as pending. */
    create(data) {
        return this.sendPostData('admin.activities.store', {}, new ActivityPayload(data, { includeStatus: false }));
    }

    update(activityId, data) {
        return this.sendPostData('admin.activities.update', activityId, ActivityPayload.from(data).as('PUT'));
    }

    /** Deletes the activity, or archives it when it has attendance records: { message, archived }. */
    remove(activityId) {
        return this.sendDeleteRequest('admin.activities.destroy', activityId);
    }

    /** Brings an archived activity back. */
    restore(activityId) {
        return this.sendPostData('admin.activities.restore', activityId);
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
