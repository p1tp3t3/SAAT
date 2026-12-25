<?php

namespace App\Http\Controllers\Modules\Shared;

use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\ScheduleActivityResource;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Kiosk;
use App\Models\Program;
use Illuminate\Support\Facades\Storage;

/**
 * Helpers shared by the activity and attendance controllers.
 */
trait ManagesActivities
{
    /** Changing an activity (edit, archive, status): administrators, and the activity organizer or program head who created it. */
    protected function authorizeOrganizerAccess(ActivitySchedule $activity): void
    {
        $user = auth()->user();

        abort_unless($user, 403, 'Authentication required.');
        abort_unless(ActivitySchedule::canBeManagedBy($activity, $user), 403, 'You can only manage your own activities.');
    }

    /** Viewing an activity and its attendance log: administrators and activity organizers see every activity, program heads their own. */
    protected function authorizeActivityView(ActivitySchedule $activity): void
    {
        $user = auth()->user();

        abort_unless($user, 403, 'Authentication required.');

        if (ActivitySchedule::visibleToStaff($user)) {
            return;
        }

        $this->authorizeOrganizerAccess($activity);
    }

    /**
     * Moves each day to pending / active / completed by its own times (a cancelled day stays cancelled).
     * The activity's status follows from its days'.
     */
    protected function syncStatusBySchedule(ActivitySchedule $activity): ActivitySchedule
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
        $activities = ActivitySchedule::query()
            ->with('programs:id,abbreviation')
            ->notArchived()
            ->scheduled()
            ->when($excludingActivityId !== null, fn ($query) => $query->where('id', '!=', $excludingActivityId))
            ->when($organizerId !== null, fn ($query) => $query->organizedBy($organizerId))
            ->orderByStart()
            ->get();

        return $activities
            ->flatMap(fn (ActivitySchedule $activity) => $activity->days()->map(fn ($day) => ScheduleActivityResource::day($activity, $day)))
            ->values()
            ->all();
    }

    /** The kiosks that can be assigned to an organizer's activities. */
    protected function kioskOptions(?int $organizerId): array
    {
        return Kiosk::where('organizer_id', $organizerId)->orderBy('id')->get()
            ->map(fn (Kiosk $kiosk) => ['id' => $kiosk->id, 'code' => $kiosk->kiosk_code])->all();
    }

    /** The programs an activity can be opened to (a program head: only the programs they hold). */
    protected function programOptions(): array
    {
        $user = auth()->user();

        return ProgramResource::many(Program::notArchived()
            // (a program divided into sections: they can be picked)
            ->with(['sections' => fn ($sections) => $sections->whereHas('program', fn ($program) => $program->where('has_sections', true))])
            ->when($user?->organizesForOwnProgramsOnly(), fn ($query) => $query->whereIn('id', $user->headedProgramIds()))
            ->orderBy('abbreviation')
            ->get());
    }

    /**
     * Whether the activity has a QR code (the browser draws it from the code).
     */
    protected function qrGenerated(ActivitySchedule $activity): bool
    {
        return $activity->days()->every(fn ($day) => filled($day->qr_code));
    }

    /** A check-in photo's file (type: in | out), checked to be one of the attendance photos on disk. */
    protected function attendancePhoto(Attendance $attendance, string $type)
    {
        abort_unless(in_array($type, ['in', 'out'], true), 404);

        return $this->photoFile($attendance->photoPath($type));
    }

    /** A check-in photo's file (a path on the "local" disk). */
    protected function photoFile(?string $path)
    {
        abort_unless($path && preg_match('~\A[A-Za-z0-9_-]+\.(?:jpg|jpeg|png)\z~i', basename($path)), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
