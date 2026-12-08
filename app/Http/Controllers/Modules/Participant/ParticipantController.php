<?php

namespace App\Http\Controllers\Modules\Participant;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Participant\ParticipantActivityResource;
use App\Models\Activity;
use App\Models\Attendance;
use App\Models\User;
use App\Support\AttendanceLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class ParticipantController extends Controller
{
    /**
     * Participant dashboard: attendance stats and open activities.
     */
    public function index(Request $request): Response
    {
        $activities = $this->theirs($request->user(), Activity::query()->notArchived()->latest(), ['pending', 'active', 'cancelled']);

        return Inertia::render('Participant/Dashboard', [
            'activities' => ParticipantActivityResource::many($activities),
            'maxGpsAccuracy' => (float) config('geofence.max_accuracy_meters', 100),
            'stats' => $this->stats($request->user()),
        ]);
    }

    /**
     * The activities of this query the student can attend, each with only the days that are for them
     * (Activity::narrowedTo), with one of these statuses (the status of their days).
     *
     * @param  array<int, string>  $statuses
     */
    private function theirs(User $user, Builder $query, array $statuses = []): Collection
    {
        return $query->availableTo($user)->get()
            ->map(fn (Activity $activity) => $activity->narrowedTo($user))
            ->filter(fn (Activity $activity) => $statuses === [] || in_array($activity->status, $statuses, true))
            ->values();
    }

    /**
     * The participant's own attendance numbers for the dashboard.
     * Rate and missed count only look at completed activities the participant was eligible for.
     */
    private function stats(User $user): array
    {
        $attendances = Attendance::where('user_id', $user->id)->whereIn('status', Attendance::ATTENDED)->get(['activity_id', 'attendance_date', 'session', 'status']);
        $attendedIds = $attendances->pluck('activity_id')->unique();
        // attendance is per day (each time slot of it): each day of a completed activity is one expected check-in
        $completed = $this->theirs($user, Activity::query(), ['completed']);
        $expectedDays = $completed->sum(fn (Activity $activity) => $activity->dayCount());
        $attendedDays = $attendances
            ->filter(fn (Attendance $attendance) => ($activity = $completed->firstWhere('id', $attendance->activity_id))
                && in_array($attendance->slot(), $activity->daySlots(), true))
            ->unique(fn (Attendance $attendance) => $attendance->activity_id.'|'.$attendance->slot())
            ->count();

        return [
            'attended' => $attendedIds->count(),
            'present' => $attendances->count(),
            // activities, like the list the card opens (Activities, ?show=missed)
            'missed' => $this->missedActivityIds($user)->count(),
            'upcoming' => $this->theirs($user, Activity::query(), ['pending', 'active'])->count(),
            'rate' => $expectedDays ? (int) round($attendedDays / $expectedDays * 100) : null,
        ];
    }

    /**
     * The completed activities (archived ones too) the participant was eligible for and missed at least one
     * day of: the dashboard's Missed count and the list it opens.
     */
    private function missedActivityIds(User $user): Collection
    {
        $attendedDays = Attendance::where('user_id', $user->id)->whereIn('status', Attendance::ATTENDED)->get(['activity_id', 'attendance_date', 'session'])
            ->groupBy('activity_id')
            ->map(fn (Collection $records) => $records->map(fn (Attendance $attendance) => $attendance->slot())->filter()->unique()->values()->all());

        return $this->theirs($user, Activity::query(), ['completed'])
            ->filter(fn (Activity $activity) => count(array_intersect($activity->daySlots(), $attendedDays->get($activity->id, []))) < $activity->dayCount())
            ->pluck('id')
            ->values();
    }

    /**
     * Every activity the participant is eligible for (newest first), with whether they attended it.
     * ?show=missed: only the completed ones they missed (the dashboard's Missed card), archived ones included.
     */
    public function activities(Request $request): Response
    {
        $user = $request->user();
        $attended = Attendance::where('user_id', $user->id)->pluck('status', 'activity_id');
        $missedOnly = $request->query('show') === 'missed';

        $activities = $this->theirs($user, Activity::query()
            ->when($missedOnly, fn ($query) => $query->whereIn('id', $this->missedActivityIds($user)), fn ($query) => $query->notArchived())
            ->orderByStart('desc'));

        return Inertia::render('Participant/Activities', [
            'activities' => $activities->map(fn (Activity $activity) => ParticipantActivityResource::one($activity, [
                'my_status' => $attended[$activity->id] ?? null,
            ]))->values(),
            'missedOnly' => $missedOnly,
        ]);
    }

    /**
     * Camera QR scanner.
     */
    public function scanner(Request $request): Response
    {
        $activities = $this->theirs($request->user(), Activity::query()->notArchived()->orderByStart(), ['pending', 'active']);

        return Inertia::render('Participant/Scanner', [
            'activities' => ParticipantActivityResource::many($activities),
            'maxGpsAccuracy' => (float) config('geofence.max_accuracy_meters', 100),
        ]);
    }

    /**
     * The participant's latest attendance records.
     */
    public function history(Request $request): Response
    {
        // every check-in that counts as attended, newest first (the same log staff see on the student's profile)
        return Inertia::render('Participant/History', [
            'history' => AttendanceLog::forUser($request->user(), attendedOnly: true),
        ]);
    }

    /**
     * Activity details with Mark Attendance (geofence + face photo).
     */
    public function show(Request $request, Activity $activity): Response
    {
        abort_unless($activity->isEligibleFor($request->user()) && ! $activity->isArchived(), 404);

        return Inertia::render('Participant/Activity', [
            'activity' => ParticipantActivityResource::one($activity->narrowedTo($request->user())),
            'maxGpsAccuracy' => (float) config('geofence.max_accuracy_meters', 100),
        ]);
    }
}
