<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Support\Collection;

class AttendanceAnalyticsService
{
    /** @var array<string, int> the participants counted per audience (audienceCount) */
    private array $audienceCounts = [];

    public function scopedAttendances(?int $organizerId = null): Collection
    {
        return Attendance::query()
            ->with(['user.program', 'user.userProgram', 'user.roles', 'activity.organizer', 'activity.schedules'])
            ->when($organizerId !== null, fn ($query) => $query->whereHas('activity', fn ($activity) => $activity->where('organizer_id', $organizerId)))
            ->get();
    }

    public function globalSummary(?int $organizerId = null, ?string $from = null, ?string $to = null): array
    {
        $activities = Activity::query()
            ->with('schedules')
            ->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId))
            ->get();
        // only days that have taken place are expected (upcoming / running / cancelled ones are not yet);
        // an activity of several days expects its students on each day
        $held = $activities->filter(fn (Activity $activity) => $this->heldDays($activity) > 0);
        $attendances = $this->eligibleAttendances($this->scopedAttendances($organizerId))
            ->filter(fn (Attendance $item) => $item->countsAsAttendedDay())
            ->when($from, fn (Collection $items) => $items->filter(fn (Attendance $item) => $item->check_in_time?->toDateString() >= $from))
            ->when($to, fn (Collection $items) => $items->filter(fn (Attendance $item) => $item->check_in_time?->toDateString() <= $to));

        $attended = $attendances->whereIn('status', Attendance::ATTENDED)->count();
        $expected = $held->sum(fn (Activity $activity) => $this->expectedOn($activity, $activity->endedDays()));
        $absent = max(0, $expected - $attended);

        return [
            'total_activities' => $activities->count(),
            'total_participants' => $expected,
            'total_attendance' => $attended,
            'present' => $attended,
            // of those attended, how many timed in late (Attendance::LATE_AFTER_MINUTES)
            'late' => $attendances->where('status', 'late')->count(),
            'absent' => $absent,
            'attendance_rate' => $expected ? min(100, round($attended / $expected * 100, 2)) : null,
            'absence_rate' => $expected ? round($absent / $expected * 100, 2) : null,
            'average_distance' => $attendances->whereNotNull('distance_from_event')->avg('distance_from_event'),
            'average_accuracy' => $attendances->whereNotNull('accuracy')->avg('accuracy'),
            'geofence_verified' => $attendances->where('verification_method', 'geofence')->count(),
        ];
    }

    public function activityPerformance(?int $organizerId = null): Collection
    {
        $activities = Activity::query()
            ->with(['organizer', 'schedules'])
            ->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId))
            ->orderByStart('desc')
            ->get();
        $attendances = $this->eligibleAttendances($this->scopedAttendances($organizerId))->groupBy('activity_id');

        return $activities->map(function (Activity $activity) use ($attendances) {
            $days = $this->heldDays($activity);
            $records = $attendances->get($activity->id, collect())->filter(fn (Attendance $item) => $item->countsAsAttendedDay());
            $attended = $records->whereIn('status', Attendance::ATTENDED)->count();
            // each student is expected on each day (for them) that has taken place; before any has, on the first day
            $expected = $this->expectedOn($activity, $days > 0 ? $activity->endedDays() : $activity->days()->take(1));
            $held = $days > 0;

            return [
                'activity' => $activity,
                'expected' => $expected,
                'present' => $attended,
                // nobody is absent from (and there is no rate for) an activity that has not taken place yet
                'absent' => $held ? max(0, $expected - $attended) : 0,
                'attendance_rate' => $held && $expected ? round($attended / $expected * 100, 2) : null,
            ];
        });
    }

    /**
     * How many check-ins are expected on these days of the activity: on each, the participants that day is for.
     *
     * @param  Collection<int, ActivitySchedule>  $days
     */
    public function expectedOn(Activity $activity, Collection $days): int
    {
        return $days->sum(fn (ActivitySchedule $day) => $this->audienceCount($activity->audienceOf($day)));
    }

    /**
     * How many participants are in an audience (Activity::audienceOf); each audience is counted once per request.
     *
     * @param  array{scope: string, program_ids: array<int, int>, year_levels: array<int, int>}  $audience
     */
    private function audienceCount(array $audience): int
    {
        return $this->audienceCounts[json_encode($audience)] ??= User::query()->withRole('Participant')
            // for all programs: participants without a program too
            ->when($audience['scope'] === 'specific', fn ($users) => $users->inPrograms($audience['program_ids']))
            // limited to year levels: those in them this semester
            ->when($audience['year_levels'] !== [], fn ($users) => $users->whereHas(
                'enrollments',
                fn ($enrollment) => $enrollment->whereIn('year_level', $audience['year_levels'])->where('semester_id', Semester::current()?->id),
            ))
            ->count();
    }

    public function programPerformance(?int $organizerId = null): Collection
    {
        $programs = Program::query()
            ->with(['users.roles', 'users.userProgram', 'users.attendances'])
            ->orderBy('abbreviation')
            ->get();
        $activities = Activity::query()
            ->with('schedules')
            ->when($organizerId !== null, fn ($query) => $query->where('organizer_id', $organizerId))
            ->get()
            ->filter(fn (Activity $activity) => $this->heldDays($activity) > 0);

        return $programs->map(function (Program $program) use ($activities) {
            $participants = $program->users->filter(fn (User $user) => $user->hasRole('Participant'));
            $eligible = 0;
            $attended = 0;

            foreach ($participants as $user) {
                $userActivities = $activities->filter(fn (Activity $activity) => $activity->isEligibleFor($user));
                $userActivityIds = $userActivities->pluck('id');
                // each day (for them) that has taken place is one expected attendance
                $eligible += $userActivities->sum(fn (Activity $activity) => $activity->endedDaysFor($user)->count());
                $attendedRecords = $user->attendances
                    ->whereIn('activity_id', $userActivityIds)
                    ->whereIn('status', Attendance::ATTENDED)
                    ->filter(fn (Attendance $item) => $this->isHeldDay($activities->firstWhere('id', $item->activity_id), $item, $user));
                $attended += $attendedRecords->count();
            }

            return [
                'program' => $program,
                'participants' => $participants->count(),
                'activities' => $eligible,
                'expected' => $eligible,
                'attended' => $attended,
                'absent' => max(0, $eligible - $attended),
                'attendance_rate' => $eligible ? round($attended / $eligible * 100, 2) : null,
            ];
        });
    }

    public function participantStats(User $user): array
    {
        $isParticipant = $user->hasRole('Participant');

        $eligibleActivities = $isParticipant
            ? Activity::query()->with('schedules')->availableTo($user)->get()
            : collect();

        $attendances = $isParticipant
            ? $user->attendances()
                ->with('activity')
                ->get()
                ->filter(fn (Attendance $item) => $item->activity && $item->activity->expects($user, $item->slot()))
            : collect();

        // every day (for them) that has ended is one expected attendance
        $eligibleActivities = $eligibleActivities->filter(fn (Activity $activity) => $this->heldDays($activity) > 0);
        $eligible = $eligibleActivities->sum(fn (Activity $activity) => $activity->endedDaysFor($user)->count());
        $attended = $attendances->whereIn('status', Attendance::ATTENDED)
            ->filter(fn (Attendance $item) => $this->isHeldDay($eligibleActivities->firstWhere('id', $item->activity_id), $item, $user))
            ->unique(fn (Attendance $item) => $item->activity_id.'|'.$item->slot())
            ->count();

        return [
            'user' => $user,
            'eligible' => $eligible,
            'attended' => $attended,
            'missed' => max(0, $eligible - $attended),
            'attendance_rate' => $eligible ? round($attended / $eligible * 100, 2) : null,
            'history' => $attendances->sortByDesc('check_in_time')->values(),
        ];
    }

    /** Days of the activity that have ended (0 for a cancelled one): each expected its participants. */
    private function heldDays(?Activity $activity): int
    {
        return $activity && $activity->status !== 'cancelled' ? $activity->endedDays()->count() : 0;
    }

    /** The user's record is for a day of this activity that has ended and was for them. */
    private function isHeldDay(?Activity $activity, Attendance $attendance, User $user): bool
    {
        return $activity !== null
            && $activity->status !== 'cancelled'
            && in_array($attendance->slot(), $activity->endedDaysFor($user)->map->slot()->all(), true);
    }

    /** The activity has ended and was not cancelled: its participants were expected to attend. */
    private function hasTakenPlace(?Activity $activity): bool
    {
        return $activity !== null
            && $activity->status !== 'cancelled'
            && ($activity->end_date ?? $activity->start_date)?->lte(now());
    }

    private function eligibleAttendances(Collection $attendances): Collection
    {
        return $attendances->filter(fn (Attendance $attendance) => $attendance->user
            && $attendance->user->hasRole('Participant')
            && $attendance->activity
            && $attendance->activity->expects($attendance->user, $attendance->slot()));
    }
}
