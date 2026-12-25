<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Services\ActivityImageService;
use App\Support\Present;
use App\Support\Sections;
use Illuminate\Http\Request;

/**
 * An activity: schedule (raw values for forms and countdowns, and pre-formatted ones), place and geofence,
 * audience (programs and year levels), images and QR code. $extra adds page-specific fields
 * (e.g. qr_generated, my_status, countdown).
 *
 * @mixin ActivitySchedule
 */
class ActivityResource extends Resource
{
    public function __construct(ActivitySchedule $activity, private array $extra = [])
    {
        parent::__construct($activity);
    }

    public function toArray(Request $request): array
    {
        $audience = $this->resource->audience();

        return [
            'id' => $this->resource->getRouteKey(),
            // the activity it is a schedule of (with its activity number), and its own number in it
            'series_id' => $this->series?->getRouteKey(),
            'activity_number' => $this->activity_number,
            'schedule_no' => $this->schedule_no,
            'schedule_title' => $this->schedule_title,
            'title' => $this->title,
            'description' => $this->description,
            'organizer_id' => $this->organizer_id,
            // whether the signed-in user may edit, archive or change the status of it (others only view it)
            'can_manage' => $request->user() !== null && ActivitySchedule::canBeManagedBy($this->resource, $request->user()),
            'organizer' => $this->relationLoaded('organizer') && $this->organizer
                ? ['id' => $this->organizer->id, 'name' => $this->organizer->name, 'email' => $this->organizer->email, 'role' => $this->organizer->primaryRoleName(), 'color' => $this->organizer->displayColor()]
                : null,
            // the place of the day that applies now (the day check-in is for, else the first day); each day's is in `schedule`
            'location' => $this->location,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'geofence_radius' => $this->geofence_radius,
            // the kiosks that take its attendance (none: all of the organizer's)
            ...$this->dayKiosks($this->resource->placeDay()),
            // check-in always verifies the location (against the day's pin)
            'geofence_enabled' => (bool) $this->resource->placeDay()?->hasPin(),
            'separate_locations' => $this->resource->hasSeveralPlaces(),
            // the QR code of the day that applies now; each day's is in `schedule` (staff only)
            'qr_code' => $this->qr_code,
            'status' => $this->status,
            'archived' => $this->resource->isArchived(),
            'archived_at' => Present::date($this->series?->archived_at),
            // who it is for; with separate_audiences each day has its own (in `schedule`), and these are all of them together
            'separate_audiences' => $this->resource->dayCount() > 1 && $this->resource->hasSeparateAudiences(),
            'program_scope' => $audience['scope'],
            'program_ids' => $audience['program_ids'],
            'programs' => ProgramResource::many($this->resource->audiencePrograms()),
            'year_levels' => $audience['year_levels'],
            // the sections it is limited to (ids for the form; "BSIT 1-A, 1-B" to show)
            'section_ids' => array_column($audience['sections'], 'id'),
            'sections_label' => Sections::label($audience['sections']),
            // from the start a Time In is late, for this many minutes; then it is closed: absent (when it opens: each day's, in `schedule`)
            'late_minutes' => Attendance::LATE_MINUTES,
            'poster_url' => ActivityImageService::url($this->resource, 'poster'),
            'venue_photo_url' => ActivityImageService::url($this->resource, 'venue'),
            // raw values for forms (datetime-local inputs) and client-side countdowns
            'start_date' => Present::date($this->start_date, 'Y-m-d\TH:i'),
            'end_date' => Present::date($this->end_date, 'Y-m-d\TH:i'),
            'start_iso' => $this->start_date?->toIso8601String(),
            'end_iso' => $this->end_date?->toIso8601String(),
            // pre-formatted display values
            'start_display' => Present::date($this->start_date, 'M d, Y g:i A'),
            'end_display' => Present::date($this->end_date, 'M d, Y g:i A'),
            'start_day' => Present::date($this->start_date),
            'end_day' => Present::date($this->end_date),
            'start_time' => Present::date($this->start_date, 'g:i A'),
            'end_time' => Present::date($this->end_date, 'g:i A'),
            // the days it runs, each with its own times and place (one for a one-day activity)
            'schedule' => $this->resource->days()->map(fn ($day) => [
                'day' => $this->resource->dayNumber($day),
                'date' => $day->dateString(),
                // the time slot of the date (1, 2, ...); slot: what it is found by; label: "Day 1 Morning"
                'session' => $day->session,
                'slot' => $day->slot(),
                'label' => $this->resource->dayName($day),
                'date_display' => $day->date->format('D, M d, Y'),
                'start_time' => Present::date($day->starts_at, 'H:i'),
                'end_time' => Present::date($day->ends_at, 'H:i'),
                'start_display' => Present::date($day->starts_at, 'g:i A'),
                'end_display' => Present::date($day->ends_at, 'g:i A'),
                'start_iso' => $day->starts_at->toIso8601String(),
                'end_iso' => $day->ends_at->toIso8601String(),
                // registration (Time In) opens this many minutes before its start
                'registration_minutes' => $day->registrationMinutes(),
                'opens_iso' => $day->opensAt()->toIso8601String(),
                'opens_display' => Present::date($day->opensAt(), 'g:i A'),
                'time_in_closes_iso' => $day->timeInClosesAt()->toIso8601String(),
                'time_in_closes_display' => Present::date($day->timeInClosesAt(), 'g:i A'),
                'qr_code' => $day->qr_code,
                'status' => $day->status,
                ...$this->dayAudience($day),
                'location' => $day->location,
                'latitude' => $day->latitude,
                'longitude' => $day->longitude,
                'geofence_radius' => $day->radius(),
                ...$this->dayKiosks($day),
                'venue_photo_url' => ActivityImageService::url($this->resource, 'venue', $day),
            ])->all(),
            'created_at' => Present::date($this->created_at),
            // (the one who created it; an administrator's: the activity organizers)
            'attendances_count' => $request->user() && $this->resource->series?->attendanceSeenBy($request->user()) ? ($this->attendances_count ?? null) : null,
            ...$this->extra,
        ];
    }

    private function dayKiosks(?ActivityDay $day): array
    {
        return ['kiosk_ids' => $day?->kiosks->modelKeys() ?? [], 'kiosk_codes' => $day?->kiosks->pluck('kiosk_code')->all() ?? []];
    }

    /** Who the day is for (its own students, or the activity's). */
    private function dayAudience(ActivityDay $day): array
    {
        $audience = $this->resource->audienceOf($day);

        return [
            'program_scope' => $audience['scope'],
            'program_ids' => $audience['program_ids'],
            'programs' => ProgramResource::many($this->resource->audiencePrograms($day)),
            'year_levels' => $audience['year_levels'],
            'section_ids' => array_column($audience['sections'], 'id'),
            'sections_label' => Sections::label($audience['sections']),
        ];
    }
}
