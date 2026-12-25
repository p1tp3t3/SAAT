import Payload from '@/Payloads/Payload';
import { slotOf } from '@/utils/schedule';

/**
 * The activity form (ActivityWizard) as the server expects it (ActivityRequest): the audience (the same every day, or
 * with separate_audiences each day's in schedule[i]), where it is held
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
            // (empty: all of the organizer's kiosks)
            kiosk_ids: place.kiosk_ids?.length ? place.kiosk_ids : null,
            remove_venue_photo: place.remove_venue_photo ? 1 : 0,
        };
        if (place.venue_photo instanceof File) {
            values.venue_photo = place.venue_photo;
        }
        return values;
    }

    /** Who can attend: the programs (only for specific ones), the year levels (none: every year level) and sections (none: all). */
    static audience(audience) {
        return {
            program_scope: audience.program_scope,
            program_ids: audience.program_scope === 'specific' ? (audience.program_ids ?? []).map(Number) : [],
            year_levels: audience.year_levels ?? [],
            section_ids: (audience.section_ids ?? []).map(Number),
        };
    }

    toObject() {
        const { includeStatus = true } = this.options;
        const data = this.data;
        // the page-only values (the places and students by slot, the preview URLs) are not sent
        const {
            places = {},
            audiences = {},
            separate_locations: separate,
            separate_audiences: separateAudiences,
            poster_url: posterUrl,
            venue_photo_url: venuePhotoUrl,
            ...rest
        } = data;
        const severalPlaces = Boolean(separate) && (data.schedule ?? []).length > 1;

        const values = {
            ...rest,
            ...ActivityPayload.audience(data),
            separate_audiences: separateAudiences ? 1 : 0,
            separate_locations: severalPlaces ? 1 : 0,
            ...ActivityPayload.place(data),
            schedule: (data.schedule ?? []).map((day) => ({
                ...day,
                ...(separateAudiences ? ActivityPayload.audience(audiences[slotOf(day)] ?? data) : {}),
                ...(severalPlaces ? ActivityPayload.place(places[slotOf(day)] ?? data) : {}),
            })),
        };
        if (!(values.venue_photo instanceof File)) {
            delete values.venue_photo;
        }
        // the poster: a newly chosen File is uploaded; otherwise only the remove flag is sent
        if (!(values.poster instanceof File)) {
            delete values.poster;
        }
        // the activity it is another schedule of
        if (!values.series) {
            delete values.series;
        }
        if (!includeStatus) {
            delete values.status;
        }
        return values;
    }
}
