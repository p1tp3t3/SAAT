<?php

namespace App\Services;

use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Support\Collection;

class AttendanceAnalyticsService
{
    /** @var array<string, array<int, int>> the participants' ids per audience (audienceIds) */
    private array $audienceIds = [];

    /** @var Collection<int, User>|null every participant, loaded once (audienceIds) */
    private ?Collection $participants = null;

    /** @var array<string, array> what the totals count, worked out once per request (tally) */
    private array $tallies = [];

    public function scopedAttendances(?int $organizerId = null): Collection
    {
        return Attendance::query()
            ->with(['user.program', 'user.latestEnrollment', 'user.roles', 'user.enrollments', 'activity.organizer', 'activity.activityDays'])
            ->when($organizerId !== null, fn ($query) => $query->whereHas('activity', fn ($activity) => $activity->organizedBy($organizerId)))
            ->get();
    }

    /**
     * The totals of the activities' days that have ended. A period, an activity or a program narrows the expected and the
     * attended alike (a program: its students).
     */
    public function globalSummary(?int $organizerId = null, ?string $from = null, ?string $to = null, ?int $activityId = null, ?int $programId = null): array
    {
        [$total, $held] = $this->tally($organizerId, $from, $to, $activityId, $programId);
        $attendances = $held->flatMap(fn (array $item) => $item['records']);
        $attended = $attendances->whereIn('status', Attendance::ATTENDED)->count();
        $expected = $held->sum(fn (array $item) => $this->expectedOn($item['activity'], $item['activity']->endedDays(), $programId));
        $absent = max(0, $expected - $attended);

        return [
            'total_activities' => $total,
            'total_participants' => $expected,
            'total_attendance' => $attended,
            'present' => $attended,
            // of those attended, how many timed in late (Attendance::timeInStatus)
            'late' => $attendances->where('status', 'late')->count(),
            'absent' => $absent,
            'attendance_rate' => $expected ? min(100, round($attended / $expected * 100, 2)) : null,
            'absence_rate' => $expected ? round($absent / $expected * 100, 2) : null,
            'average_distance' => $attendances->whereNotNull('distance_from_event')->avg('distance_from_event'),
            'average_accuracy' => $attendances->whereNotNull('accuracy')->avg('accuracy'),
        ];
    }

    /**
     * The records the totals count (globalSummary): the ids.
     *
     * @return array<int, int>
     */
    public function countedIds(?int $organizerId = null, ?string $from = null, ?string $to = null, ?int $activityId = null, ?int $programId = null): array
    {
        return $this->tally($organizerId, $from, $to, $activityId, $programId)[1]->flatMap(fn (array $item) => $item['records']->pluck('id'))->all();
    }

    /**
     * The absences the totals count (globalSummary), the latest first: each participant a day was for who did not attend it.
     *
     * @return Collection<int, array{activity: ActivitySchedule, day: ActivityDay, user: User}>
     */
    public function absences(?int $organizerId = null, ?string $from = null, ?string $to = null, ?int $activityId = null, ?int $programId = null): Collection
    {
        [, $held] = $this->tally($organizerId, $from, $to, $activityId, $programId);

        return $held
            ->flatMap(function (array $item) use ($programId) {
                $attended = $item['records']->whereIn('status', Attendance::ATTENDED)->groupBy(fn (Attendance $record) => $record->slot())->map->pluck('user_id');

                return $item['activity']->endedDays()->flatMap(fn (ActivityDay $day) => collect($this->audienceIds($item['activity'], $day, $programId))
                    ->diff($attended->get($day->slot(), []))
                    ->map(fn (int $id) => ['activity' => $item['activity'], 'day' => $day, 'user' => $this->participants->find($id)]));
            })
            ->sortBy([fn (array $a, array $b) => $b['day']->starts_at <=> $a['day']->starts_at, fn (array $a, array $b) => strcasecmp($a['user']->name, $b['user']->name)])
            ->values();
    }

    /** What the totals are made of (globalSummary), by activity, the latest first: expected, attended, late, absent and the rate. */
    public function rates(?int $organizerId = null, ?string $from = null, ?string $to = null, ?int $activityId = null, ?int $programId = null): Collection
    {
        return $this->tally($organizerId, $from, $to, $activityId, $programId)[1]
            ->map(function (array $item) use ($programId) {
                $expected = $this->expectedOn($item['activity'], $item['activity']->endedDays(), $programId);
                $attended = $item['records']->whereIn('status', Attendance::ATTENDED)->count();

                return [
                    'activity' => $item['activity'],
                    'expected' => $expected,
                    'attended' => $attended,
                    'late' => $item['records']->where('status', 'late')->count(),
                    'absent' => max(0, $expected - $attended),
                    'attendance_rate' => $expected ? min(100, round($attended / $expected * 100, 2)) : null,
                ];
            })
            ->filter(fn (array $row) => $row['expected'] > 0)
            ->sortByDesc(fn (array $row) => $row['activity']->endedDays()->last()->starts_at)
            ->values();
    }

    /**
     * What the totals count: how many activities there are, and those with days that have ended (in the period), each with the
     * records of its participants on those days. Only days that have taken place are expected (upcoming, running and
     * cancelled ones are not); an activity of several days expects its students on each day.
     *
     * @return array{0: int, 1: Collection<int, array{activity: ActivitySchedule, records: Collection<int, Attendance>}>}
     */
    private function tally(?int $organizerId, ?string $from, ?string $to, ?int $activityId, ?int $programId): array
    {
        return $this->tallies[json_encode(func_get_args())] ??= (function () use ($organizerId, $from, $to, $activityId, $programId) {
            $activities = ActivitySchedule::query()
                ->with('activityDays')
                ->when($organizerId !== null, fn ($query) => $query->organizedBy($organizerId))
                ->when($activityId, fn ($query, $id) => $query->whereKey($id))
                ->get()
                ->each(fn (ActivitySchedule $activity) => $activity->countWithin($from, $to));
            $records = $this->eligibleAttendances($this->scopedAttendances($organizerId), $programId)->groupBy('activity_schedule_id');

            return [
                ActivitySchedule::countActivities($activities),
                $activities->filter(fn (ActivitySchedule $activity) => $this->heldDays($activity) > 0)
                    ->map(fn (ActivitySchedule $activity) => ['activity' => $activity, 'records' => $this->onEndedDays($activity, $records->get($activity->id, collect()))])
                    ->toBase()
                    ->values(),
            ];
        })();
    }

    /**
     * Each activity's expected, attended and rate; a period (its days in it) or a program (its students) narrows them.
     * expected and present count a student once per day; expected_participants and attended_participants once in all.
     */
    public function activityPerformance(?int $organizerId = null, ?string $from = null, ?string $to = null, ?int $programId = null): Collection
    {
        $activities = ActivitySchedule::query()
            ->with(['organizer', 'activityDays'])
            ->when($organizerId !== null, fn ($query) => $query->organizedBy($organizerId))
            ->orderByStart('desc')
            ->get()
            ->each(fn (ActivitySchedule $activity) => $activity->countWithin($from, $to));
        $attendances = $this->eligibleAttendances($this->scopedAttendances($organizerId), $programId)->groupBy('activity_schedule_id');

        return $activities->map(function (ActivitySchedule $activity) use ($attendances, $programId) {
            $held = $this->heldDays($activity) > 0;
            $records = $attendances->get($activity->id, collect());
            // the days that have ended; before any has, the check-ins so far
            $checkIns = ($held ? $this->onEndedDays($activity, $records) : $records)->whereIn('status', Attendance::ATTENDED);
            $attended = $checkIns->count();
            // each student is expected on each day (for them) that has taken place; before any has, on the first day
            $expected = $this->expectedOn($activity, $held ? $activity->endedDays() : $activity->days()->take(1), $programId);

            return [
                'activity' => $activity,
                'expected' => $expected,
                'present' => $attended,
                'expected_participants' => $this->participantsOn($activity, $held ? $activity->endedDays() : $activity->days(), $programId),
                'attended_participants' => $checkIns->unique('user_id')->count(),
                // nobody is absent from (and there is no rate for) an activity that has not taken place yet
                'absent' => $held ? max(0, $expected - $attended) : 0,
                'attendance_rate' => $held && $expected ? round($attended / $expected * 100, 2) : null,
            ];
        });
    }

    /** The records for the activity's ended days (ActivitySchedule::endedDays). */
    private function onEndedDays(ActivitySchedule $activity, Collection $records): Collection
    {
        $slots = $activity->endedDays()->map->slot()->all();

        return $records->filter(fn (Attendance $item) => in_array($item->slot(), $slots, true))->values();
    }

    /**
     * How many check-ins are expected on these days of the activity: on each, the participants that day is for
     * (of one program, when given).
     *
     * @param  Collection<int, ActivityDay>  $days
     */
    public function expectedOn(ActivitySchedule $activity, Collection $days, ?int $programId = null): int
    {
        return $days->sum(fn (ActivityDay $day) => count($this->audienceIds($activity, $day, $programId)));
    }

    /** How many different participants these days are for (each counted once). */
    private function participantsOn(ActivitySchedule $activity, Collection $days, ?int $programId = null): int
    {
        return $days->flatMap(fn (ActivityDay $day) => $this->audienceIds($activity, $day, $programId))->unique()->count();
    }

    /**
     * The participants a day is for (ActivitySchedule::isEligibleOn), of a program now when given; each audience is looked up once per request.
     *
     * @return array<int, int>
     */
    private function audienceIds(ActivitySchedule $activity, ActivityDay $day, ?int $programId = null): array
    {
        $this->participants ??= User::query()->withRole('Participant')->with(['latestEnrollment', 'enrollments', 'profile', 'program'])->get();

        return $this->audienceIds[json_encode([$activity->audienceOf($day), Semester::idOn($day->dateString()), $programId])] ??= $this->participants
            ->filter(fn (User $user) => ($programId === null || $user->program_id === $programId) && $activity->isEligibleOn($user, $day))
            ->pluck('id')
            ->all();
    }

    public function programPerformance(?int $organizerId = null): Collection
    {
        $programs = Program::query()
            ->with(['users.roles', 'users.latestEnrollment', 'users.enrollments', 'users.attendances'])
            ->orderBy('abbreviation')
            ->get();
        $activities = ActivitySchedule::query()
            ->with('activityDays')
            ->when($organizerId !== null, fn ($query) => $query->organizedBy($organizerId))
            ->get()
            ->filter(fn (ActivitySchedule $activity) => $this->heldDays($activity) > 0);

        return $programs->map(function (Program $program) use ($activities) {
            $participants = $program->users->filter(fn (User $user) => $user->hasRole('Participant'));
            $eligible = 0;
            $attended = 0;

            foreach ($participants as $user) {
                $userActivities = $activities->filter(fn (ActivitySchedule $activity) => $activity->isEligibleFor($user));
                $userActivityIds = $userActivities->pluck('id');
                // each day (for them) that has taken place is one expected attendance
                $eligible += $userActivities->sum(fn (ActivitySchedule $activity) => $activity->endedDaysFor($user)->count());
                $attendedRecords = $user->attendances
                    ->whereIn('activity_schedule_id', $userActivityIds)
                    ->whereIn('status', Attendance::ATTENDED)
                    ->filter(fn (Attendance $item) => $this->isHeldDay($activities->firstWhere('id', $item->activity_schedule_id), $item, $user));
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
            ? ActivitySchedule::query()->with('activityDays')->availableTo($user)->get()
            : collect();

        $attendances = $isParticipant
            ? $user->attendances()
                ->with('activity')
                ->get()
                ->filter(fn (Attendance $item) => $item->activity && $item->activity->expects($user, $item->slot()))
            : collect();

        // every day (for them) that has ended is one expected attendance
        $eligibleActivities = $eligibleActivities->filter(fn (ActivitySchedule $activity) => $this->heldDays($activity) > 0);
        $eligible = $eligibleActivities->sum(fn (ActivitySchedule $activity) => $activity->endedDaysFor($user)->count());
        $attended = $attendances->whereIn('status', Attendance::ATTENDED)
            ->filter(fn (Attendance $item) => $this->isHeldDay($eligibleActivities->firstWhere('id', $item->activity_schedule_id), $item, $user))
            ->unique(fn (Attendance $item) => $item->activity_schedule_id.'|'.$item->slot())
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

    /**
     * The days participantStats counts, the latest first: each day (for them) that has ended, with their record, or none when
     * they missed it.
     *
     * @return Collection<int, array{activity: ActivitySchedule, day: ActivityDay, record: ?Attendance}>
     */
    public function participantDays(User $user): Collection
    {
        $records = $user->attendances()->with(Attendance::KIOSK)->whereIn('status', Attendance::ATTENDED)->get()->keyBy(fn (Attendance $item) => $item->activity_schedule_id.'|'.$item->slot());

        return ActivitySchedule::query()->with('activityDays')->availableTo($user)->get()->toBase()
            ->filter(fn (ActivitySchedule $activity) => $this->heldDays($activity) > 0)
            ->flatMap(fn (ActivitySchedule $activity) => $activity->endedDaysFor($user)->toBase()->map(fn (ActivityDay $day) => [
                'activity' => $activity,
                'day' => $day,
                'record' => $records->get($activity->id.'|'.$day->slot()),
            ]))
            ->sortByDesc(fn (array $item) => $item['day']->starts_at)
            ->values();
    }

    /** Days of the activity that have ended (0 for a cancelled one): each expected its participants. */
    private function heldDays(?ActivitySchedule $activity): int
    {
        return $activity && $activity->status !== 'cancelled' ? $activity->endedDays()->count() : 0;
    }

    /** The user's record is for a day of this activity that has ended and was for them. */
    private function isHeldDay(?ActivitySchedule $activity, Attendance $attendance, User $user): bool
    {
        return $activity !== null
            && $activity->status !== 'cancelled'
            && in_array($attendance->slot(), $activity->endedDaysFor($user)->map->slot()->all(), true);
    }

    /** The activity has ended and was not cancelled: its participants were expected to attend. */
    private function hasTakenPlace(?ActivitySchedule $activity): bool
    {
        return $activity !== null
            && $activity->status !== 'cancelled'
            && ($activity->end_date ?? $activity->start_date)?->lte(now());
    }

    private function eligibleAttendances(Collection $attendances, ?int $programId = null): Collection
    {
        return $attendances->filter(fn (Attendance $attendance) => $attendance->user
            && $attendance->user->hasRole('Participant')
            && ($programId === null || (int) $attendance->user->program_id === $programId)
            && $attendance->activity
            && $attendance->activity->expects($attendance->user, $attendance->slot()));
    }
}
