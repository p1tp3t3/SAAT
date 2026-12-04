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
 * Each call resolves with the server's { message, ... }.
 */
export default class ActivityService extends Service {
    /** A place's values as the server expects them (a new venue photo File is uploaded; otherwise only the remove flag). */
    static placePayload(place) {
        const payload = {
            location: place.location ?? '',
            latitude: place.latitude === '' ? null : place.latitude,
            longitude: place.longitude === '' ? null : place.longitude,
            geofence_radius:
                place.geofence_radius === '' || place.geofence_radius === null || place.geofence_radius === undefined ? 100 : Math.round(Number(place.geofence_radius)),
            remove_venue_photo: place.remove_venue_photo ? 1 : 0,
        };
        if (place.venue_photo instanceof File) {
            payload.venue_photo = place.venue_photo;
        }
        return payload;
    }

    /**
     * Turns the activity form's values into what the server expects. Where it is held: one place for every day
     * (location, latitude, ... at the top), or with separate_locations, each day's place in schedule[i].
     */
    static payload(data, { includeStatus = true } = {}) {
        const { places = {}, separate_locations: separate, poster_url: posterUrl, venue_photo_url: venuePhotoUrl, ...rest } = data;
        const severalPlaces = Boolean(separate) && (data.schedule ?? []).length > 1;

        const payload = {
            ...rest,
            program_ids: data.program_scope === 'specific' ? data.program_ids.map(Number) : [],
            max_participants: data.max_participants === '' ? null : data.max_participants,
            year_levels: data.year_levels ?? [],
            separate_locations: severalPlaces ? 1 : 0,
            ...ActivityService.placePayload(data),
            schedule: (data.schedule ?? []).map((day) => (severalPlaces ? { ...day, ...ActivityService.placePayload(places[day.date] ?? data) } : day)),
        };
        if (!(payload.venue_photo instanceof File)) {
            delete payload.venue_photo;
        }
        // the poster: a newly chosen File is uploaded; otherwise only the remove flag is sent
        if (!(payload.poster instanceof File)) {
            delete payload.poster;
        }
        if (!includeStatus) {
            delete payload.status;
        }
        return payload;
    }

    /**
     * The payload as multipart form data, so the poster and venue photo (File objects) can be uploaded.
     * Arrays become key[] entries (arrays of objects key[i][field], e.g. the schedule's days and their venue
     * photos), null becomes ''
     * (Laravel reads it as null), booleans 1 / 0.
     */
    static formData(payload, method = null) {
        const form = new FormData();
        Object.entries(payload).forEach(([key, value]) => {
            if (Array.isArray(value) && value.some((item) => item !== null && typeof item === 'object')) {
                value.forEach((item, index) => Object.entries(item).forEach(([field, fieldValue]) => form.append(`${key}[${index}][${field}]`, fieldValue ?? '')));
            } else if (Array.isArray(value)) {
                value.forEach((item) => form.append(`${key}[]`, item));
            } else if (value instanceof File) {
                form.append(key, value);
            } else if (typeof value === 'boolean') {
                form.append(key, value ? '1' : '0');
            } else {
                form.append(key, value ?? '');
            }
        });
        if (method) {
            form.append('_method', method); // PHP only reads uploaded files on POST
        }
        return form;
    }

    /** Resolves with { message, activity: { id } }. New activities start as pending. */
    create(data) {
        return this.sendPostData('admin.activities.store', {}, ActivityService.formData(ActivityService.payload(data, { includeStatus: false })));
    }

    update(activityId, data) {
        return this.sendPostData('admin.activities.update', activityId, ActivityService.formData(ActivityService.payload(data), 'PUT'));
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
