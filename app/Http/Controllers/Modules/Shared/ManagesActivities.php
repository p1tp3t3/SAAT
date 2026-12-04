<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Resources\Modules\Shared\ScheduleActivityResource;
use App\Models\Activity;
use App\Models\Attendance;
use Illuminate\Support\Facades\Storage;

/**
 * Helpers shared by the activity and attendance controllers.
 */
trait ManagesActivities
{
    protected function authorizeManagerAccess(Activity $activity): void
    {
        $user = auth()->user();

        abort_unless($user, 403, 'Authentication required.');

        if ($user->hasRole('Administrator')) {
            return;
        }

        // activity managers and program heads run the activities they created
        if ($user->organizesActivities() && (int) $activity->manager_id === (int) $user->id) {
            return;
        }

        abort(403, 'You can only manage your own activities.');
    }

    /**
     * Moves each day to pending / active / completed by its own times (a cancelled day stays cancelled).
     * The activity's status follows from its days'.
     */
    protected function syncStatusBySchedule(Activity $activity): Activity
    {
        $now = now();

        foreach ($activity->days() as $day) {
            $target = $day->statusAt($now);
            if ($day->status !== $target) {
                $day->update(['status' => $target]);
            }
        }

        return $activity;
    }

    /**
     * Every scheduled activity day, for the conflict-aware calendar (an activity of several days: one entry per day).
     */
    protected function scheduleActivities(?int $excludingActivityId = null, ?int $managerId = null): array
    {
        $activities = Activity::query()
            ->select(['id', 'title'])
            ->scheduled()
            ->when($excludingActivityId !== null, fn ($query) => $query->where('id', '!=', $excludingActivityId))
            ->when($managerId !== null, fn ($query) => $query->where('manager_id', $managerId))
            ->orderByStart()
            ->get();

        return $activities
            ->flatMap(fn (Activity $activity) => $activity->days()->map(fn ($day) => ScheduleActivityResource::day($activity, $day)))
            ->values()
            ->all();
    }

    /**
     * Whether the activity has a QR code (the browser draws it from the code).
     */
    protected function qrGenerated(Activity $activity): bool
    {
        return $activity->days()->every(fn ($day) => filled($day->qr_code));
    }

    /** A check-in photo's file (type: in | out), checked to be one of the attendance photos on disk. */
    protected function attendancePhoto(Attendance $attendance, string $type)
    {
        abort_unless(in_array($type, ['in', 'out'], true), 404);

        $path = $attendance->photoPath($type);
        abort_unless($path && preg_match('~\A[A-Za-z0-9_-]+\.(?:jpg|jpeg|png)\z~i', basename($path)), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
