<?php

namespace App\Support;

use App\Models\ActivitySchedule;
use App\Models\Attendance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * The attendance kiosk's links (App\Http\Controllers\Modules\Shared\KioskController): signed, so the kiosk opens
 * without signing in, but only by a link staff got from the activity page (it cannot be guessed or made from the
 * activity's own address). They stop working a day after the activity's last day.
 */
class KioskLink
{
    /** The kiosk screen. */
    public static function url(ActivitySchedule $activity): string
    {
        return URL::temporarySignedRoute('kiosk.show', self::expires($activity), ['activity' => $activity]);
    }

    /** Its live feed. */
    public static function feedUrl(ActivitySchedule $activity): string
    {
        return URL::temporarySignedRoute('kiosk.feed', self::expires($activity), ['activity' => $activity]);
    }

    /** A check-in photo on it (type: in | out). */
    public static function photoUrl(ActivitySchedule $activity, Attendance $attendance, string $type = 'in'): string
    {
        return URL::temporarySignedRoute('kiosk.photo', self::expires($activity), ['activity' => $activity, 'attendance' => $attendance->id, 'type' => $type]);
    }

    /**
     * The kiosk's public broadcast channel (App\Events\AttendanceEvent): a name no one can guess or make from the
     * activity (a keyed hash), as a kiosk is not signed in. Only "new attendance" goes on it, no names or photos.
     */
    public static function channel(ActivitySchedule $activity): string
    {
        return 'kiosk.'.substr(hash_hmac('sha256', 'kiosk-channel|'.$activity->id, (string) config('app.key')), 0, 40);
    }

    /** A day after the activity's last day ends (at least a day from now). */
    public static function expires(ActivitySchedule $activity): Carbon
    {
        $end = $activity->end_date ? Carbon::parse($activity->end_date) : now();

        return $end->max(now())->copy()->addDay();
    }
}
