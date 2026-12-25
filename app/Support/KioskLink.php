<?php

namespace App\Support;

use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Kiosk;
use Illuminate\Support\Facades\URL;

/**
 * The attendance kiosks' links (App\Http\Controllers\Modules\Shared\KioskController): signed, so the kiosk opens
 * without signing in, but only by a link staff got from the activity page (it cannot be guessed or made from the
 * activity's own address). They have no expiry time: a kiosk is used at all of its organizer's activities.
 */
class KioskLink
{
    /** The kiosk screen. */
    public static function url(Kiosk $kiosk): string
    {
        return self::of('kiosk.show', $kiosk);
    }

    /** Where a device starts it. */
    public static function startUrl(Kiosk $kiosk): string
    {
        return self::of('kiosk.start', $kiosk);
    }

    /** Its live feed. */
    public static function feedUrl(Kiosk $kiosk): string
    {
        return self::of('kiosk.feed', $kiosk);
    }

    /** Where it sends its location. */
    public static function locationUrl(Kiosk $kiosk): string
    {
        return self::of('kiosk.location', $kiosk);
    }

    /**
     * Where it sends the attendance of students who enter their ID number on it. The activity's, with the kiosk as a detail: what a
     * kiosk kept while offline is still accepted after it was disconnected or deleted.
     */
    public static function submitUrl(Kiosk $kiosk, ActivitySchedule $activity): string
    {
        return URL::signedRoute('kiosk.submit', ['activity' => $activity, 'kiosk' => $kiosk->getRouteKey()]);
    }

    /** A check-in photo on it (type: in | out): only for a day, the feed gives new ones. */
    public static function photoUrl(ActivitySchedule $activity, Attendance $attendance, string $type = 'in'): string
    {
        return URL::temporarySignedRoute('kiosk.photo', now()->addDay(), ['activity' => $activity, 'attendance' => $attendance->id, 'type' => $type]);
    }

    /**
     * The public broadcast channel of an organizer's kiosks (App\Events\AttendanceEvent): a name no one can guess or make from
     * their account (a keyed hash), as a kiosk is not signed in. Only "new attendance" goes on it, no names or photos.
     */
    public static function channel(int $organizerId): string
    {
        return 'kiosk.'.substr(hash_hmac('sha256', 'kiosk-channel|'.$organizerId, (string) config('app.key')), 0, 40);
    }

    private static function of(string $route, Kiosk $kiosk): string
    {
        return URL::signedRoute($route, ['kiosk' => $kiosk]);
    }
}
