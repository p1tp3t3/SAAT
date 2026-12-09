<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Shared\ActivityResource;
use App\Http\Resources\Modules\Shared\AttendanceLogResource;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Support\KioskLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The attendance kiosk: a full screen for a display at the venue (the QR code of the day that applies now, a clock
 * and the day's check-ins). It opens without signing in, by its signed link (App\Support\KioskLink): staff get the
 * link with "Open Kiosk" on the activity page; it cannot be guessed or made from the activity's own address, and
 * it stops working a day after the activity's last day.
 */
class KioskController extends Controller
{
    use ManagesActivities;

    /** "Open Kiosk" (staff who can see the activity): to the kiosk's signed link. */
    public function open(ActivitySchedule $activity): RedirectResponse
    {
        $this->authorizeActivityView($activity);

        return redirect()->away(KioskLink::url($activity));
    }

    /** The kiosk screen (signed link, no sign-in). */
    public function show(ActivitySchedule $activity): Response
    {
        return Inertia::render('Shared/Attendance/Kiosk', [
            'activity' => ActivityResource::one($this->syncStatusBySchedule($activity)),
            'feedUrl' => KioskLink::feedUrl($activity),
            // its public broadcast channel (a secret name): the feed refreshes as soon as someone checks in
            'channel' => KioskLink::channel($activity),
        ]);
    }

    /** The kiosk's live feed: the latest check-ins, their photos by signed links too. */
    public function feed(ActivitySchedule $activity): JsonResponse
    {
        $attendances = Attendance::query()
            ->where('activity_schedule_id', $activity->id)
            ->with('user:id,email')
            ->latest('check_in_time')
            ->latest('id')
            ->limit(15)
            ->get();

        return response()->json([
            'attendances' => collect(AttendanceLogResource::many($attendances))->map(fn (array $row, int $index) => [
                ...$row,
                'photo_url' => $row['photo_url'] ? KioskLink::photoUrl($activity, $attendances[$index]) : null,
                'time_out_photo_url' => $row['time_out_photo_url'] ? KioskLink::photoUrl($activity, $attendances[$index], 'out') : null,
            ])->values(),
        ]);
    }

    /** A check-in photo on the kiosk (signed link). */
    public function photo(ActivitySchedule $activity, Attendance $attendance, string $type = 'in')
    {
        abort_unless((int) $attendance->activity_schedule_id === (int) $activity->id, 404);

        return $this->attendancePhoto($attendance, $type);
    }
}
