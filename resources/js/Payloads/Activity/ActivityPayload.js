import Payload from '@/Payloads/Payload';

/**
 * The activity form (ActivityWizard) as the server expects it (ActivityRequest): the audience, where it is held
 * (one place for every day, or with separate_locations each day's place in schedule[i]), and the poster and venue
 * photos, which are uploaded only when newly chosen (Files). Always multipart.
 *
 *   activityService.create(form.data)  // new ActivityPayload(data, { includeStatus: false })
 *   activityService.update(id, form.data)  // new ActivityPayload(data).as('PUT')
 *
 * options.includeStatus: send the status (false for a new activity, which starts as pending).
 */
export default class ActivityPayload extends Payload {
    static multipart = true;

    /** A place's values (a new venue photo File is uploaded; otherwise only the remove flag). */
    static place(place) {
        const values = {
            location: place.location ?? '',
            latitude: place.latitude === '' ? null : place.latitude,
            longitude: place.longitude === '' ? null : place.longitude,
            geofence_radius:
                place.geofence_radius === '' || place.geofence_radius === null || place.geofence_radius === undefined ? 100 : Math.round(Number(place.geofence_radius)),
            remove_venue_photo: place.remove_venue_photo ? 1 : 0,
        };
        if (place.venue_photo instanceof File) {
            values.venue_photo = place.venue_photo;
        }
        return values;
    }

    toObject() {
        const { includeStatus = true } = this.options;
        const data = this.data;
        // the page-only values (the places by date, the preview URLs) are not sent
        const { places = {}, separate_locations: separate, poster_url: posterUrl, venue_photo_url: venuePhotoUrl, ...rest } = data;
        const severalPlaces = Boolean(separate) && (data.schedule ?? []).length > 1;

        const values = {
            ...rest,
            program_ids: data.program_scope === 'specific' ? (data.program_ids ?? []).map(Number) : [],
            year_levels: data.year_levels ?? [],
            separate_locations: severalPlaces ? 1 : 0,
            ...ActivityPayload.place(data),
            schedule: (data.schedule ?? []).map((day) => (severalPlaces ? { ...day, ...ActivityPayload.place(places[day.date] ?? data) } : day)),
        };
        if (!(values.venue_photo instanceof File)) {
            delete values.venue_photo;
        }
        // the poster: a newly chosen File is uploaded; otherwise only the remove flag is sent
        if (!(values.poster instanceof File)) {
            delete values.poster;
        }
        if (!includeStatus) {
            delete values.status;
        }
        return values;
    }
}
