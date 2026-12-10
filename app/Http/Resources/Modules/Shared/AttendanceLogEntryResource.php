<?php

namespace App\Http\Resources\Modules\Shared;

use App\Http\Resources\Modules\Shared\Report\AnalyticsAttendanceResource;
use App\Models\Attendance;
use App\Support\Present;
use Illuminate\Http\Request;

/**
 * A check-in of a student's attendance log (App\Support\AttendanceLog): the analytics record (the activity, the
 * day, Time In / Time Out, status, distance), the activity's page key, where the phone placed them and that day's
 * venue, for the map. Load activity.schedules and user.program beforehand.
 *
 * @mixin Attendance
 */
class AttendanceLogEntryResource extends AnalyticsAttendanceResource
{
    public function __construct(Attendance $attendance)
    {
        parent::__construct($attendance, true);
    }

    public function toArray(Request $request): array
    {
        $day = $this->activity->dayOfSlot($this->slot());

        return [
            ...parent::toArray($request),
            // the activity's page address (its encrypted key)
            'activity_key' => $this->activity->getRouteKey(),
            // which time the activity was held (its schedule's own title)
            'schedule_title' => $this->activity->schedule_title,
            // "Day 2", "Day 2 Morning" (null for an activity of one day)
            'day_label' => $day && $this->activity->dayCount() > 1 ? $this->activity->dayName($day) : null,
            'sort_value' => $this->check_in_time?->getTimestamp() ?? 0,
            'location' => $day?->location ?? $this->activity->location,
            'check_in_full' => Present::date($this->check_in_time, 'M d, Y g:i A') ?? '—',
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy' => $this->accuracy,
            'venue' => $day ? [
                'latitude' => $day->latitude,
                'longitude' => $day->longitude,
                'geofence_radius' => $day->radius(),
                'location' => $day->location,
                'date_display' => $day->date->format('D, M d, Y'),
            ] : null,
        ];
    }
}
