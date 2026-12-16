<?php

namespace App\Support;

use App\Http\Resources\Modules\Shared\AttendanceLogEntryResource;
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
        $records = Attendance::with(['activity.activityDays', 'user.program', ...Attendance::KIOSKS])
            ->where('user_id', $user->id)
            ->whereHas('activity')
            ->when($attendedOnly, fn ($query) => $query->whereIn('status', Attendance::ATTENDED))
            ->latest('check_in_time')
            ->get();

        return AttendanceLogEntryResource::many($records);
    }
}
