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
    /** Changing an activity (edit, archive, status): administrators, and the activity organizer or program head who created it. */
    protected function authorizeOrganizerAccess(Activity $activity): void
    {
        $user = auth()->user();

        abort_unless($user, 403, 'Authentication required.');
        abort_unless(Activity::canBeManagedBy($activity, $user), 403, 'You can only manage your own activities.');
    }

    /** Viewing an activity and its attendance log: administrators and activity organizers see every activity, program heads their own. */
    protected function authorizeActivityView(Activity $activity): void
    {
        $user = auth()->user();

        abort_unless($user, 403, 'Authentication required.');

        if (Activity::visibleToStaff($user)) {
            return;
        }

        $this->authorizeOrganizerAccess($activity);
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
     * Every scheduled activity day, for the conflict-aware calendar (an activity of several days: one entry per day),
     * with who it is for. Archived activities are left out.
     */
    protected function scheduleActivities(?int $excludingActivityId = null, ?int $organizerId = null): array
    {
        $activities = Activity::query()
            ->select(['id', 'title', 'program_scope', 'year_levels'])
            ->with('programs:id,abbreviation')
            ->notArchived()
            ->scheduled()
            ->when($excludingActivityId !== null, fn ($query) => $query->where('id', '!=', $excludingActivityId))
            ->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId))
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
