<?php

namespace App\Http\Controllers\Modules\Participant;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Participant\ParticipantActivityResource;
use App\Http\Resources\Modules\Participant\StandbyKioskResource;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Kiosk;
use App\Models\User;
use App\Services\AttendanceAnalyticsService;
use App\Support\AttendanceLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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
        $activities = $this->theirs($request->user(), ActivitySchedule::query()->notArchived()->latest(), ['pending', 'active', 'cancelled']);

        return Inertia::render('Participant/Dashboard', [
            'activities' => ParticipantActivityResource::many($activities),
            'maxGpsAccuracy' => (float) config('geofence.max_accuracy_meters', 100),
            'stats' => $this->stats($request->user()),
        ]);
    }

    /**
     * The activities of this query the student can attend, each with only the days that are for them
     * (ActivitySchedule::narrowedTo), with one of these statuses (the status of their days).
     *
     * @param  array<int, string>  $statuses
     */
    private function theirs(User $user, Builder $query, array $statuses = []): Collection
    {
        ActivityDay::updateStatuses();

        return $query->availableTo($user)->get()
            ->map(fn (ActivitySchedule $activity) => $activity->narrowedTo($user))
            ->filter(fn (ActivitySchedule $activity) => $statuses === [] || in_array($activity->status, $statuses, true))
            ->values();
    }

    /**
     * The participant's own attendance numbers for the dashboard. The rate is the one staff see on their profile
     * (AttendanceAnalyticsService::participantStats): of their days that have ended, those they attended.
     */
    private function stats(User $user): array
    {
        $rate = app(AttendanceAnalyticsService::class)->participantStats($user)['attendance_rate'];
        $attendances = Attendance::where('user_id', $user->id)->whereIn('status', Attendance::ATTENDED)->pluck('activity_schedule_id');

        return [
            'attended' => $attendances->unique()->count(),
            'present' => $attendances->count(),
            // activities, like the list the card opens (Activities, ?show=missed)
            'missed' => $this->missedActivityIds($user)->count(),
            'upcoming' => $this->theirs($user, ActivitySchedule::query()->notArchived(), ['pending', 'active'])->count(),
            'rate' => $rate === null ? null : (int) round($rate),
        ];
    }

    /**
     * The completed activities (archived ones too) the participant was eligible for and missed at least one
     * day of (that was held): the dashboard's Missed count and the list it opens.
     */
    private function missedActivityIds(User $user): Collection
    {
        $attended = Attendance::where('user_id', $user->id)->whereIn('status', Attendance::ATTENDED)->get(['activity_schedule_id', 'attendance_date', 'session'])
            ->map(fn (Attendance $attendance) => $attendance->activity_schedule_id.'|'.$attendance->slot());

        return $this->theirs($user, ActivitySchedule::query(), ['completed'])
            ->filter(fn (ActivitySchedule $activity) => $activity->endedDaysFor($user)->contains(fn (ActivityDay $day) => ! $attended->contains($activity->id.'|'.$day->slot())))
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
        $records = Attendance::where('user_id', $user->id)->get(['activity_schedule_id', 'attendance_date', 'session', 'status'])->groupBy('activity_schedule_id');
        $missedOnly = $request->query('show') === 'missed';

        $activities = $this->theirs($user, ActivitySchedule::query()
            ->when($missedOnly, fn ($query) => $query->whereIn('id', $this->missedActivityIds($user)), fn ($query) => $query->notArchived())
            ->orderByStart('desc'));

        return Inertia::render('Participant/Activities', [
            'activities' => $activities->map(function (ActivitySchedule $activity) use ($records, $user) {
                $mine = $records->get($activity->id, collect());
                // a schedule of several days (for them): how many of its held days they attended
                $days = $activity->days()->filter(fn (ActivityDay $day) => $activity->takesPlace($day) && $activity->isEligibleOn($user, $day));
                $held = $activity->endedDaysFor($user)->map->slot();
                $attendedDays = $mine->whereIn('status', Attendance::ATTENDED)->map->slot()->unique()->intersect($held)->count();

                return ParticipantActivityResource::one($activity, [
                    'my_status' => $mine->first()?->status,
                    'my_days' => $days->count() > 1 ? ['attended' => $attendedDays, 'held' => $held->count(), 'total' => $days->count()] : null,
                ]);
            })->values(),
            'missedOnly' => $missedOnly,
        ]);
    }

    /**
     * Camera QR scanner.
     */
    public function scanner(Request $request): Response
    {
        $activities = $this->theirs($request->user(), ActivitySchedule::query()->notArchived()->orderByStart(), ['pending', 'active']);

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
    public function show(Request $request, ActivitySchedule $activity): Response|RedirectResponse
    {
        // a kiosk's QR code opened with the phone's camera: the kiosk is for all of its organizer's activities of the day
        $code = (string) $request->query('code');
        if ($kiosk = $activity->kioskOfCode($code)) {
            $theirs = $activity->dayOfCode($code)->setRelation('activity', $activity)->forStudent($request->user(), now());
            if ($theirs->activity->isNot($activity)) {
                // (a kiosk that is not for theirs: only its page, with its own kiosks on the map)
                return to_route('participant.activities.show', ['activity' => $theirs->activity, ...($theirs->servedBy($kiosk->id) ? ['scan' => 1, 'code' => $kiosk->codeFor($theirs)] : [])]);
            }
        }

        abort_unless($activity->isEligibleFor($request->user()) && ! $activity->isArchived(), 404);

        return Inertia::render('Participant/Activity', [
            'activity' => ParticipantActivityResource::one($activity->narrowedTo($request->user())),
            'maxGpsAccuracy' => (float) config('geofence.max_accuracy_meters', 100),
        ]);
    }

    /** The activity's kiosks on standby (running now) and where they are, for the student's map; and the one they have to Time Out at today. */
    public function kiosks(Request $request, ActivitySchedule $activity): JsonResponse
    {
        abort_unless($activity->isEligibleFor($request->user()) && ! $activity->isArchived(), 404);

        return response()->json([
            // (its organizer's: they are there on its days)
            'kiosks' => StandbyKioskResource::many(($activity->isHeldToday() ? $activity->kiosks()->get() : collect())
                ->filter(fn (Kiosk $kiosk) => $activity->placeDay()->servedBy($kiosk->id) && $kiosk->status() === 'active' && $kiosk->location())
                ->values()),
            // the kiosk of their Time In, until they Time Out (Attendance::otherKiosk)
            'time_out_at' => Attendance::with('kiosk:id,kiosk_code')
                ->where('activity_schedule_id', $activity->id)
                ->where('user_id', $request->user()->id)
                ->whereDate('attendance_date', today())
                ->whereNotNull('check_in_time')
                ->whereNull('check_out_time')
                ->latest('check_in_time')
                ->first()?->kiosk?->kiosk_code,
        ]);
    }
}
