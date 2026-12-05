<?php

namespace App\Support;

use App\Http\Resources\Modules\Shared\Report\AnalyticsAttendanceResource;
use App\Models\Attendance;
use App\Models\User;

/**
 * A student's attendance log, newest first: each check-in (the activity, the day, Time In / Time Out, present or
 * late, distance) with where the phone placed them and that day's venue, for the map. The same on the student
 * profile (staff) and on the student's own Attendance History (resources/js/Components/Lists/StudentAttendanceLog.jsx).
 */
class AttendanceLog
{
    /**
     * @param  bool  $attendedOnly  only check-ins that count as attended (present or late)
     * @return array<int, array<string, mixed>>
     */
    public static function forUser(User $user, bool $attendedOnly = false): array
    {
        $records = Attendance::with(['activity.schedules', 'user.program'])
            ->where('user_id', $user->id)
            ->whereHas('activity')
            ->when($attendedOnly, fn ($query) => $query->whereIn('status', Attendance::ATTENDED))
            ->latest('check_in_time')
            ->get();

        return $records->map(function (Attendance $attendance) {
            $day = $attendance->activity->days()->first(fn ($day) => $day->dateString() === $attendance->dayDate());

            return [
                ...(new AnalyticsAttendanceResource($attendance, true))->resolve(request()),
                // the activity's page address (its encrypted key)
                'activity_key' => $attendance->activity->getRouteKey(),
                'location' => $day?->location ?? $attendance->activity->location,
                'check_in_full' => Present::date($attendance->check_in_time, 'M d, Y g:i A') ?? '—',
                'latitude' => $attendance->latitude,
                'longitude' => $attendance->longitude,
                'accuracy' => $attendance->accuracy,
                'venue' => $day ? [
                    'latitude' => $day->latitude,
                    'longitude' => $day->longitude,
                    'geofence_radius' => $day->radius(),
                    'location' => $day->location,
                    'date_display' => $day->date->format('D, M d, Y'),
                ] : null,
            ];
        })->all();
    }
}
