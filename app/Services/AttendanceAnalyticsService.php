<?php

namespace App\Services;

use App\Models\ActivityDay;
use App\Models\ActivitySchedule;
use App\Models\Attendance;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use App\Support\ReportScope;
use Illuminate\Support\Collection;

class AttendanceAnalyticsService
{
    /** @var array<string, array<int, int>> the students' ids per audience (audienceIds) */
    private array $audienceIds = [];

    /** @var Collection<int, User>|null every student, loaded once (audienceIds) */
    private ?Collection $students = null;

    /** @var array<string, array> what the totals count, worked out once per request (tally) */
    private array $tallies = [];

    /** The attendance records of the scope's activities (an organizer id: theirs; null: all). */
    public function scopedAttendances(ReportScope|int|null $scope = null): Collection
    {
        $scope = ReportScope::of($scope);

        return Attendance::query()
            ->with(['user.program', 'user.latestEnrollment', 'user.roles', 'user.enrollments', 'activity.organizer', 'activity.activityDays'])
            ->when(! $scope->all(), fn ($query) => $query->whereHas('activity', fn ($activity) => $scope->activities($activity)))
            ->get();
    }

    /**
     * The programs whose students count: the one picked, else the scope's (a program head's), else all (null).
     *
     * @return array<int, int>|null
     */
    private static function programsOf(ReportScope $scope, ?int $programId): ?array
    {
        return $programId !== null ? [$programId] : $scope->programIds;
    }

    /**
     * The totals of the activities' days that have ended. A period, an activity or a program narrows the expected and the
     * attended alike (a program: its students).
     */
    public function globalSummary(ReportScope|int|null $organizerId = null, ?string $from = null, ?string $to = null, ?int $activityId = null, ?int $programId = null): array
    {
        [$total, $held] = $this->tally($organizerId, $from, $to, $activityId, $programId);
        $programs = self::programsOf(ReportScope::of($organizerId), $programId);
        $attendances = $held->flatMap(fn (array $item) => $item['records']);
        $attended = $attendances->whereIn('status', Attendance::ATTENDED)->count();
        $expected = $held->sum(fn (array $item) => $this->expectedOn($item['activity'], $item['activity']->endedDays(), $programs));
        $absent = max(0, $expected - $attended);

        return [
            'total_activities' => $total,
            'total_students' => $expected,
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
    public function countedIds(ReportScope|int|null $organizerId = null, ?string $from = null, ?string $to = null, ?int $activityId = null, ?int $programId = null): array
    {
        return $this->tally($organizerId, $from, $to, $activityId, $programId)[1]->flatMap(fn (array $item) => $item['records']->pluck('id'))->all();
    }

    /**
     * The absences the totals count (globalSummary), the latest first: each student a day was for who did not attend it.
     *
     * @return Collection<int, array{activity: ActivitySchedule, day: ActivityDay, user: User}>
     */
    public function absences(ReportScope|int|null $organizerId = null, ?string $from = null, ?string $to = null, ?int $activityId = null, ?int $programId = null): Collection
    {
        [, $held] = $this->tally($organizerId, $from, $to, $activityId, $programId);
        $programs = self::programsOf(ReportScope::of($organizerId), $programId);

        return $held
            ->flatMap(function (array $item) use ($programs) {
                $attended = $item['records']->whereIn('status', Attendance::ATTENDED)->groupBy(fn (Attendance $record) => $record->slot())->map->pluck('user_id');

                return $item['activity']->endedDays()->flatMap(fn (ActivityDay $day) => collect($this->audienceIds($item['activity'], $day, $programs))
                    ->diff($attended->get($day->slot(), []))
                    ->map(fn (int $id) => ['activity' => $item['activity'], 'day' => $day, 'user' => $this->students->find($id)]));
            })
            ->sortBy([fn (array $a, array $b) => $b['day']->starts_at <=> $a['day']->starts_at, fn (array $a, array $b) => strcasecmp($a['user']->name, $b['user']->name)])
            ->values();
    }

    /** What the totals are made of (globalSummary), by activity, the latest first: expected, attended, late, absent and the rate. */
    public function rates(ReportScope|int|null $organizerId = null, ?string $from = null, ?string $to = null, ?int $activityId = null, ?int $programId = null): Collection
    {
        $programs = self::programsOf(ReportScope::of($organizerId), $programId);

        return $this->tally($organizerId, $from, $to, $activityId, $programId)[1]
            ->map(function (array $item) use ($programs) {
                $expected = $this->expectedOn($item['activity'], $item['activity']->endedDays(), $programs);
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
     * records of its students on those days. Only days that have taken place are expected (upcoming, running and
     * cancelled ones are not); an activity of several days expects its students on each day.
     *
     * @return array{0: int, 1: Collection<int, array{activity: ActivitySchedule, records: Collection<int, Attendance>}>}
     */
    private function tally(ReportScope|int|null $organizerId, ?string $from, ?string $to, ?int $activityId, ?int $programId): array
    {
        $scope = ReportScope::of($organizerId);

        return $this->tallies[json_encode([$scope, $from, $to, $activityId, $programId])] ??= (function () use ($scope, $from, $to, $activityId, $programId) {
            $activities = ActivitySchedule::query()
                ->with('activityDays')
                ->tap(fn ($query) => $scope->activities($query))
                ->when($activityId, fn ($query, $id) => $query->whereKey($id))
                ->get()
                ->each(fn (ActivitySchedule $activity) => $activity->countWithin($from, $to));
            $records = $this->eligibleAttendances($this->scopedAttendances($scope), self::programsOf($scope, $programId))->groupBy('activity_schedule_id');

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
     * expected and present count a student once per day; expected_students and attended_students once in all.
     */
    public function activityPerformance(ReportScope|int|null $organizerId = null, ?string $from = null, ?string $to = null, ?int $programId = null): Collection
    {
        $scope = ReportScope::of($organizerId);
        $programs = self::programsOf($scope, $programId);
        $activities = ActivitySchedule::query()
            ->with(['organizer', 'activityDays'])
            ->tap(fn ($query) => $scope->activities($query))
            ->orderByStart('desc')
            ->get()
            ->each(fn (ActivitySchedule $activity) => $activity->countWithin($from, $to));
        $attendances = $this->eligibleAttendances($this->scopedAttendances($scope), $programs)->groupBy('activity_schedule_id');

        return $activities->map(function (ActivitySchedule $activity) use ($attendances, $programs) {
            $held = $this->heldDays($activity) > 0;
            $records = $attendances->get($activity->id, collect());
            // the days that have ended; before any has, the check-ins so far
            $checkIns = ($held ? $this->onEndedDays($activity, $records) : $records)->whereIn('status', Attendance::ATTENDED);
            $attended = $checkIns->count();
            // each student is expected on each day (for them) that has taken place; before any has, on the first day
            $expected = $this->expectedOn($activity, $held ? $activity->endedDays() : $activity->days()->take(1), $programs);

            return [
                'activity' => $activity,
                'expected' => $expected,
                'present' => $attended,
                'expected_students' => $this->studentsOn($activity, $held ? $activity->endedDays() : $activity->days(), $programs),
                'attended_students' => $checkIns->unique('user_id')->count(),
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
     * How many check-ins are expected on these days of the activity: on each, the students that day is for
     * (of one program, when given).
     *
     * @param  Collection<int, ActivityDay>  $days
     */
    public function expectedOn(ActivitySchedule $activity, Collection $days, int|array|null $programId = null): int
    {
        return $days->sum(fn (ActivityDay $day) => count($this->audienceIds($activity, $day, $programId)));
    }

    /** How many different students these days are for (each counted once). */
    private function studentsOn(ActivitySchedule $activity, Collection $days, int|array|null $programId = null): int
    {
        return $days->flatMap(fn (ActivityDay $day) => $this->audienceIds($activity, $day, $programId))->unique()->count();
    }

    /**
     * The students a day is for (ActivitySchedule::isEligibleOn), of a program now when given; each audience is looked up once per request.
     *
     * @return array<int, int>
     */
    private function audienceIds(ActivitySchedule $activity, ActivityDay $day, int|array|null $programId = null): array
    {
        // (one program, several, or all: null)
        $programs = is_int($programId) ? [$programId] : $programId;
        $this->students ??= User::query()->withRole('Student')->with(['latestEnrollment', 'enrollments', 'profile', 'program'])->get();

        return $this->audienceIds[json_encode([$activity->audienceOf($day), Semester::idOn($day->dateString()), $programs])] ??= $this->students
            ->filter(fn (User $user) => ($programs === null || in_array((int) $user->program_id, $programs, true)) && $activity->isEligibleOn($user, $day))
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
            $students = $program->users->filter(fn (User $user) => $user->hasRole('Student'));
            $eligible = 0;
            $attended = 0;

            foreach ($students as $user) {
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
                'students' => $students->count(),
                'activities' => $eligible,
                'expected' => $eligible,
                'attended' => $attended,
                'absent' => max(0, $eligible - $attended),
                'attendance_rate' => $eligible ? round($attended / $eligible * 100, 2) : null,
            ];
        });
    }

    /**
     * A student's attendance, per activity (as the rolling average: all of an activity's schedules and days
     * together, CollectHistory): the activities with an ended day for them (eligible), those they came to on at least
     * one day (attended) or on none (missed), and the rate: the average share of each activity's days they attended.
     */
    public function studentStats(User $user): array
    {
        $isStudent = $user->hasRole('Student');

        $attendances = $isStudent
            ? $user->attendances()
                ->with('activity')
                ->get()
                ->filter(fn (Attendance $item) => $item->activity && $item->activity->expects($user, $item->slot()))
            : collect();

        $activities = $isStudent ? $this->studentActivities($user) : collect();

        return [
            'user' => $user,
            'eligible' => $activities->count(),
            'attended' => $activities->where('attended', '>', 0)->count(),
            'missed' => $activities->where('attended', 0)->count(),
            'attendance_rate' => $activities->isNotEmpty() ? round($activities->avg(fn (array $activity) => $activity['attended'] / $activity['days']) * 100, 2) : null,
            'history' => $attendances->sortByDesc('check_in_time')->values(),
        ];
    }

    /**
     * The days studentStats counts, the latest first: each day (for them) that has ended, with their record, or none when
     * they missed it, and what they did at its activity overall (activity_attended: on at least one of its days).
     *
     * @return Collection<int, array{activity: ActivitySchedule, day: ActivityDay, record: ?Attendance, activity_attended: bool}>
     */
    public function studentDays(User $user): Collection
    {
        $records = $user->attendances()->with(Attendance::KIOSK)->whereIn('status', Attendance::ATTENDED)->get()->keyBy(fn (Attendance $item) => $item->activity_schedule_id.'|'.$item->slot());

        $days = ActivitySchedule::query()->with('activityDays')->availableTo($user)->get()->toBase()
            ->filter(fn (ActivitySchedule $activity) => $this->heldDays($activity) > 0)
            ->flatMap(fn (ActivitySchedule $activity) => $activity->endedDaysFor($user)->toBase()->map(fn (ActivityDay $day) => [
                'activity' => $activity,
                'day' => $day,
                'record' => $records->get($activity->id.'|'.$day->slot()),
            ]));
        $attendedActivities = $days->groupBy(fn (array $item) => self::activityKey($item['activity']))
            ->filter(fn (Collection $items) => $items->contains(fn (array $item) => $item['record'] !== null))
            ->keys();

        return $days
            ->map(fn (array $item) => [...$item, 'activity_attended' => $attendedActivities->contains(self::activityKey($item['activity']))])
            ->sortByDesc(fn (array $item) => $item['day']->starts_at)
            ->values();
    }

    /** Each activity the student was expected at (its schedules together): its ended days for them, and how many they attended. */
    private function studentActivities(User $user): Collection
    {
        return $this->studentDays($user)
            ->groupBy(fn (array $item) => self::activityKey($item['activity']))
            ->map(fn (Collection $items) => ['days' => $items->count(), 'attended' => $items->whereNotNull('record')->count()])
            ->values();
    }

    /** An activity (all of its schedules): the schedule's activity, or the schedule itself when it has none. */
    private static function activityKey(ActivitySchedule $schedule): string
    {
        return $schedule->activity_id ? (string) $schedule->activity_id : 'schedule-'.$schedule->id;
    }

    /** Days of the activity that have ended (0 for a cancelled one): each expected its students. */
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

    /** The activity has ended and was not cancelled: its students were expected to attend. */
    private function hasTakenPlace(?ActivitySchedule $activity): bool
    {
        return $activity !== null
            && $activity->status !== 'cancelled'
            && ($activity->end_date ?? $activity->start_date)?->lte(now());
    }

    /** @param  array<int, int>|null  $programs  the programs whose students count (null: all) */
    private function eligibleAttendances(Collection $attendances, ?array $programs = null): Collection
    {
        return $attendances->filter(fn (Attendance $attendance) => $attendance->user
            && $attendance->user->hasRole('Student')
            && ($programs === null || in_array((int) $attendance->user->program_id, $programs, true))
            && $attendance->activity
            && $attendance->activity->expects($attendance->user, $attendance->slot()));
    }
}
