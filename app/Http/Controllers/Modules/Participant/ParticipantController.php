<?php

namespace App\Http\Controllers\Modules\Participant;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Participant\AttendanceHistoryResource;
use App\Http\Resources\Modules\Participant\ParticipantActivityResource;
use App\Models\Activity;
use App\Models\Attendance;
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
        $activities = Activity::availableTo($request->user())
            ->notArchived()
            ->status(['pending', 'active', 'cancelled'])
            ->latest()
            ->get();

        return Inertia::render('Participant/Dashboard', [
            'activities' => ParticipantActivityResource::many($activities),
            'maxGpsAccuracy' => (float) config('geofence.max_accuracy_meters', 100),
            'stats' => $this->stats($request->user()),
        ]);
    }

    /**
     * The participant's own attendance numbers for the dashboard.
     * Rate and missed count only look at completed activities the participant was eligible for.
     */
    private function stats($user): array
    {
        $attendances = Attendance::where('user_id', $user->id)->whereIn('status', Attendance::ATTENDED)->get(['activity_id', 'attendance_date', 'status']);
        $attendedIds = $attendances->pluck('activity_id')->unique();
        // attendance is per day: each day of a completed activity is one expected check-in
        $completed = Activity::availableTo($user)->status('completed')->with('schedules')->get();
        $expectedDays = $completed->sum(fn (Activity $activity) => $activity->dayCount());
        $attendedDays = $attendances
            ->filter(fn (Attendance $attendance) => ($activity = $completed->firstWhere('id', $attendance->activity_id))
                && in_array($attendance->attendance_date?->format('Y-m-d') ?? $activity->start_date?->format('Y-m-d'), $activity->dayDates(), true))
            ->unique(fn (Attendance $attendance) => $attendance->activity_id.'|'.$attendance->attendance_date?->format('Y-m-d'))
            ->count();

        return [
            'attended' => $attendedIds->count(),
            'present' => $attendances->count(),
            // activities, like the list the card opens (Activities, ?show=missed)
            'missed' => $this->missedActivityIds($user)->count(),
            'upcoming' => Activity::availableTo($user)->status(['pending', 'active'])->count(),
            'rate' => $expectedDays ? (int) round($attendedDays / $expectedDays * 100) : null,
        ];
    }

    /**
     * The completed activities (archived ones too) the participant was eligible for and missed at least one
     * day of: the dashboard's Missed count and the list it opens.
     */
    private function missedActivityIds($user): Collection
    {
        $attendedDays = Attendance::where('user_id', $user->id)->whereIn('status', Attendance::ATTENDED)->get(['activity_id', 'attendance_date'])
            ->groupBy('activity_id')
            ->map(fn (Collection $records) => $records->map(fn (Attendance $attendance) => $attendance->attendance_date?->format('Y-m-d'))->filter()->unique()->values()->all());

        return Activity::availableTo($user)->status('completed')->with('schedules')->get()
            ->filter(fn (Activity $activity) => count(array_intersect($activity->dayDates(), $attendedDays->get($activity->id, []))) < $activity->dayCount())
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

        $activities = Activity::availableTo($user)
            ->when($missedOnly, fn ($query) => $query->whereIn('id', $this->missedActivityIds($user)), fn ($query) => $query->notArchived())
            ->orderByStart('desc')
            ->get();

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
        $activities = Activity::availableTo($request->user())
            ->notArchived()
            ->status(['pending', 'active'])
            ->orderByStart()
            ->get();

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
        // every activity they attended, newest first
        $history = Attendance::with('activity')
            ->where('user_id', $request->user()->id)
            ->whereIn('status', Attendance::ATTENDED)
            ->whereHas('activity')
            ->latest('check_in_time')
            ->get();

        return Inertia::render('Participant/History', [
            'history' => AttendanceHistoryResource::many($history),
        ]);
    }

    /**
     * Activity details with Mark Attendance (geofence + face photo).
     */
    public function show(Request $request, Activity $activity): Response
    {
        abort_unless($activity->isEligibleFor($request->user()) && ! $activity->isArchived(), 404);

        return Inertia::render('Participant/Activity', [
            'activity' => ParticipantActivityResource::one($activity),
            'maxGpsAccuracy' => (float) config('geofence.max_accuracy_meters', 100),
        ]);
    }
}
