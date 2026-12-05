<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Resource;
use App\Models\Activity;
use App\Services\ActivityImageService;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * An activity: schedule (raw values for forms and countdowns, and pre-formatted ones), place and geofence,
 * audience (programs and year levels), images and QR code. $extra adds page-specific fields
 * (e.g. qr_generated, my_status, countdown).
 *
 * @mixin Activity
 */
class ActivityResource extends Resource
{
    public function __construct(Activity $activity, private array $extra = [])
    {
        parent::__construct($activity);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getRouteKey(),
            'title' => $this->title,
            'description' => $this->description,
            'organizer_id' => $this->organizer_id,
            // whether the signed-in user may edit, archive or change the status of it (others only view it)
            'can_manage' => $request->user() !== null && Activity::canBeManagedBy($this->resource, $request->user()),
            'organizer' => $this->relationLoaded('organizer') && $this->organizer
                ? ['id' => $this->organizer->id, 'name' => $this->organizer->name, 'email' => $this->organizer->email, 'role' => $this->organizer->primaryRoleName(), 'color' => $this->organizer->displayColor()]
                : null,
            // the place of the day that applies now (the day check-in is for, else the first day); each day's is in `schedule`
            'location' => $this->location,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'geofence_radius' => $this->geofence_radius,
            // check-in always verifies the location (against the day's pin)
            'geofence_enabled' => (bool) $this->resource->placeDay()?->hasPin(),
            'separate_locations' => $this->resource->hasSeveralPlaces(),
            // the QR code of the day that applies now; each day's is in `schedule` (staff only)
            'qr_code' => $this->qr_code,
            'status' => $this->status,
            'archived' => $this->archived_at !== null,
            'archived_at' => Present::date($this->archived_at),
            'program_scope' => $this->program_scope ?? 'all',
            'program_ids' => $this->programIds(),
            'programs' => ProgramResource::many($this->program_scope === 'specific' ? $this->programs : collect()),
            'year_levels' => $this->yearLevels(),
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
            'schedule' => $this->resource->days()->values()->map(fn ($day, $index) => [
                'day' => $index + 1,
                'date' => $day->dateString(),
                'date_display' => $day->date->format('D, M d, Y'),
                'start_time' => Present::date($day->starts_at, 'H:i'),
                'end_time' => Present::date($day->ends_at, 'H:i'),
                'start_display' => Present::date($day->starts_at, 'g:i A'),
                'end_display' => Present::date($day->ends_at, 'g:i A'),
                'start_iso' => $day->starts_at->toIso8601String(),
                'end_iso' => $day->ends_at->toIso8601String(),
                'qr_code' => $day->qr_code,
                'status' => $day->status,
                'location' => $day->location,
                'latitude' => $day->latitude,
                'longitude' => $day->longitude,
                'geofence_radius' => $day->radius(),
                'venue_photo_url' => ActivityImageService::url($this->resource, 'venue', $day),
            ])->all(),
            'created_at' => Present::date($this->created_at),
            'attendances_count' => $this->attendances_count ?? null,
            ...$this->extra,
        ];
    }
}
