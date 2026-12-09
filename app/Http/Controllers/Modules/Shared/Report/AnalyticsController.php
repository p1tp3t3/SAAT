<?php

namespace App\Http\Controllers\Modules\Shared\Report;

use App\Http\Controllers\Controller;
use App\Http\Resources\Modules\Shared\ProgramResource;
use App\Http\Resources\Modules\Shared\Report\AnalyticsActivityResource;
use App\Http\Resources\Modules\Shared\Report\AnalyticsAttendanceResource;
use App\Http\Resources\Modules\Shared\RollingAverageResource;
use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\User;
use App\Services\AttendanceAnalysisService;
use App\Services\AttendanceAnalyticsService;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function activity(ActivitySchedule $activity, AttendanceAnalyticsService $analytics): Response
    {
        $this->authorizeActivity($activity);
        $activity->load('organizer');

        $attendances = Attendance::with('user.program', 'user.userProgram', 'user.roles', 'user.enrollments')
            ->where('activity_schedule_id', $activity->id)
            ->latest('check_in_time')
            ->get()
            ->filter(fn (Attendance $attendance) => $attendance->user
                && $attendance->user->hasRole('Participant')
                && $activity->expects($attendance->user, $attendance->slot()))
            ->values();

        // one check-in per student and day: the days that have started (before any has: the first day)
        $started = $activity->days()->filter(fn (ActivityDay $day) => $activity->takesPlace($day) && $day->starts_at->lte(now()))->values();
        $counted = $started->isNotEmpty() ? $started : $activity->days()->take(1);
        $expected = $analytics->expectedOn($activity, $counted);
        // the check-ins of those days (not of a cancelled day, or of one only open for registration)
        $slots = $counted->map->slot()->all();
        $onCounted = $attendances->filter(fn (Attendance $item) => in_array($item->slot(), $slots, true))->values();
        $attended = $onCounted->whereIn('status', Attendance::ATTENDED)->count();
        $absent = max(0, $expected - $attended);
        $durations = $attendances
            ->filter(fn (Attendance $item) => $item->check_in_time && $item->check_out_time)
            ->map(fn (Attendance $item) => $item->check_in_time->diffInMinutes($item->check_out_time));
        $averageDistance = $attendances->whereNotNull('distance_from_event')->avg('distance_from_event');

        return Inertia::render('Shared/Analytics/Activity', [
            'activity' => AnalyticsActivityResource::one($activity),
            'summary' => [
                'expected' => $expected,
                'attended' => $attended,
                'present' => $attended,
                'absent' => $absent,
                'attendance_rate' => $expected ? min(100, round($attended / $expected * 100, 2)) : null,
                'average_duration' => $durations->isNotEmpty() ? round($durations->avg(), 1) : null,
                'average_distance' => $averageDistance === null ? null : number_format((float) $averageDistance, 1),
            ],
            'programBreakdown' => $this->activityPrograms($activity, $onCounted, $counted),
            'days' => $this->activityDays($activity, $attendances, $analytics),
            'checkInTimes' => $this->checkInTimes($attendances),
            'attendances' => AnalyticsAttendanceResource::many($attendances),
        ]);
    }

    public function participant(User $user, AttendanceAnalysisService $analyses, AttendanceAnalyticsService $analytics): Response
    {
        $this->authorizeParticipant($user);
        $user->load('program', 'roles');

        $stats = $analytics->participantStats($user);
        $analysis = $analyses->analyzeUser($user->fresh()->load(['program', 'userProgram', 'currentEnrollment', 'attendances.activity']));

        return Inertia::render('Shared/Analytics/Participant', [
            'participant' => [
                'id' => $user->id,
                'name' => $user->name,
                'program' => ProgramResource::one($user->program),
            ],
            'stats' => [
                'eligible' => $stats['eligible'],
                'attended' => $stats['attended'],
                'missed' => $stats['missed'],
                'attendance_rate' => $stats['attendance_rate'],
            ],
            'history' => AnalyticsAttendanceResource::many($stats['history'], true),
            'analysis' => RollingAverageResource::one($analysis),
            // the activities the rolling-average pipeline used, oldest first
            'analysisWindow' => $analysis['window'],
        ]);
    }

    /**
     * Each day of the activity: who checked in that day out of the students it is for (null rate for days not held yet).
     */
    protected function activityDays(ActivitySchedule $activity, Collection $attendances, AttendanceAnalyticsService $analytics): array
    {
        $present = $attendances->whereIn('status', Attendance::ATTENDED);

        return $activity->days()->values()->map(function (ActivityDay $day) use ($activity, $present, $analytics) {
            $expected = $analytics->expectedOn($activity, collect([$day]));
            $attended = $present->filter(fn (Attendance $item) => $item->slot() === $day->slot())->count();
            $held = $activity->takesPlace($day) && $day->starts_at->lte(now());

            return [
                'day' => $activity->dayNumber($day),
                'date' => $day->dateString(),
                'slot' => $day->slot(),
                'label' => $activity->dayName($day),
                'date_display' => $day->starts_at->format('D, M d'),
                'status' => $day->status,
                'attended' => $attended,
                'expected' => $expected,
                'attendance_rate' => $held && $expected ? round($attended / $expected * 100, 2) : null,
            ];
        })->all();
    }

    /**
     * How many check-ins (Time In) fell in each 15 minutes of the day, from the first to the last, gaps included.
     *
     * @return array<int, array{time: string, label: string, count: int}>
     */
    protected function checkInTimes(Collection $attendances): array
    {
        $minutes = $attendances
            ->whereIn('status', Attendance::ATTENDED)
            ->filter(fn (Attendance $item) => $item->check_in_time)
            ->map(fn (Attendance $item) => intdiv($item->check_in_time->hour * 60 + $item->check_in_time->minute, 15) * 15);

        if ($minutes->isEmpty()) {
            return [];
        }

        $counts = $minutes->countBy();
        $slots = [];
        for ($slot = $minutes->min(); $slot <= $minutes->max(); $slot += 15) {
            $time = now()->startOfDay()->addMinutes($slot);
            $slots[] = ['time' => $time->format('H:i'), 'label' => $time->format('g:i A'), 'count' => $counts[$slot] ?? 0];
        }

        return $slots;
    }

    /** Each program's students, and their check-ins out of those expected on these days. */
    protected function activityPrograms(ActivitySchedule $activity, Collection $attendances, Collection $days): Collection
    {
        $participants = User::query()
            ->with('program', 'userProgram', 'roles', 'enrollments')
            ->withRole('Participant')
            ->get()
            ->filter(fn (User $participant) => $activity->isEligibleFor($participant))
            ->groupBy(fn (User $participant) => $participant->program_id ?? 0);

        return $participants->map(function (Collection $programParticipants) use ($activity, $attendances, $days) {
            $userIds = $programParticipants->pluck('id');
            $attendedCount = $attendances->whereIn('user_id', $userIds)->whereIn('status', Attendance::ATTENDED)->count();
            $expected = $programParticipants->sum(fn (User $participant) => $days->filter(fn (ActivityDay $day) => $activity->isEligibleOn($participant, $day))->count());
            $program = $programParticipants->first()->program;

            return [
                'program' => $program instanceof Program ? $program->abbreviation : null,
                'participants' => $programParticipants->count(),
                'expected' => $expected,
                'attended' => $attendedCount,
                'attendance_rate' => $expected ? min(100, round($attendedCount / $expected * 100, 2)) : null,
            ];
        })->values();
    }

    /** An activity's analytics: for the activity organizer or program head who runs it (not administrators). */
    protected function authorizeActivity(ActivitySchedule $activity): void
    {
        $user = auth()->user();

        if ($user->organizesActivities() && (int) $activity->organizer_id === (int) $user->id) {
            return;
        }

        abort(403);
    }

    protected function authorizeParticipant(User $participant): void
    {
        $user = auth()->user();

        // student analytics are for activity organizers (and program heads), not administrators
        if ($participant->id === $user->id) {
            return;
        }

        if ($user->hasRole('Activity Organizer')
            && $participant->hasRole('Participant')
            && ActivitySchedule::availableTo($participant)->organizedBy($user->id)->exists()) {
            return;
        }

        // a Program Head sees the students of the programs they hold
        if ($user->hasRole('Program Head')
            && $participant->hasRole('Participant')
            && in_array((int) $participant->program_id, $user->headedProgramIds(), true)) {
            return;
        }

        abort(403);
    }
}
