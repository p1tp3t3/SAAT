<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\Present;
use App\Support\TermFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Attendance of a group of students at a group of activities: the students of a Program Head's programs,
 * or the students an Activity Organizer's activities are open to.
 * An activity counts once it has ended; every student it is open to is expected at it.
 */
class ProgramAttendanceService
{
    public function __construct(private AttendanceAnalysisService $analyses) {}

    /**
     * The students in a year level (1-4), or all of them (null): their year level in the semester picked with the
     * School Year / Semester dropdowns, else in the current semester.
     */
    public function inYearLevel(Collection $students, ?int $yearLevel, ?TermFilter $term = null): Collection
    {
        if ($yearLevel === null) {
            return $students;
        }

        return $students->filter(fn (User $student) => ($term ? $term->yearLevelOf($student) : (int) $student->currentEnrollment?->year_level) === $yearLevel)->values();
    }

    /** ?year_level=1-4 of a list page, or null (every year level). */
    public static function pickedYearLevel(Request $request): ?int
    {
        $level = $request->integer('year_level');

        return array_key_exists($level, Enrollment::YEAR_LEVELS) ? $level : null;
    }

    /**
     * The programs' participants (every participant when null), with their attendance records.
     *
     * @param  array<int, int>|null  $programIds
     */
    public function students(?array $programIds): Collection
    {
        return User::query()
            ->withRole('Participant')
            ->when($programIds !== null, fn ($query) => $query->inPrograms($programIds))
            ->with(['roles', 'userProgram', 'program', 'currentEnrollment', 'enrollments', 'attendances.activity.schedules'])
            ->orderByName()
            ->get();
    }

    /**
     * Activities open to any of the programs (cancelled ones left out), newest first.
     *
     * @param  array<int, int>  $programIds
     */
    public function activities(array $programIds): Collection
    {
        return Activity::query()
            ->forPrograms($programIds)
            ->status(['pending', 'active', 'completed'])
            ->with(['organizer', 'schedules'])
            ->orderByStart('desc')
            ->get();
    }

    public function hasEnded(Activity $activity): bool
    {
        return ($activity->end_date ?? $activity->start_date)->lte(now());
    }

    /** Days of the activity that have ended: each one expects its students (attendance is per day). */
    public function endedDays(Activity $activity): int
    {
        return $activity->endedDays()->count();
    }

    /** Records for days of this activity that have ended, at most one per day. */
    private function heldRecords(Activity $activity, Collection $records): Collection
    {
        $slots = $activity->endedDays()->map->slot()->all();

        return $records->filter(fn (Attendance $record) => in_array($record->slot(), $slots, true));
    }

    /**
     * Expected / attended per activity, counting only the given students.
     *
     * @return Collection<int, array{activity: Activity, expected: int, present: int, absent: ?int, attendance_rate: ?float}>
     */
    public function activityStats(Collection $activities, Collection $students): Collection
    {
        $records = $students->flatMap(fn (User $student) => $student->attendances)->groupBy('activity_id');
        $byId = $students->keyBy('id');

        return $activities->map(function (Activity $activity) use ($records, $students, $byId) {
            // each student on each day that has ended and is for them (before any has: the students it is open to)
            $expected = $this->endedDays($activity) > 0
                ? $students->sum(fn (User $student) => $activity->endedDaysFor($student)->count())
                : $students->filter(fn (User $student) => $activity->isEligibleFor($student))->count();
            $attended = $this->heldRecords($activity, $records->get($activity->id, collect())->whereIn('status', Attendance::ATTENDED))
                ->filter(fn (Attendance $record) => $activity->expects($byId[$record->user_id], $record->slot()));
            $present = $attended->count();
            $ended = $this->hasEnded($activity);

            return [
                'activity' => $activity,
                'ended' => $ended,
                'expected' => $expected,
                'present' => $present,
                // nobody is absent from an activity that is still running or upcoming
                'absent' => $ended ? max(0, $expected - $present) : null,
                'attendance_rate' => $ended && $expected ? round($present / $expected * 100, 2) : null,
            ];
        });
    }

    /**
     * Each student's eligible (ended) activities, attended, missed and rate.
     */
    public function studentStats(Collection $students, Collection $activities): Collection
    {
        $ended = $activities->filter(fn (Activity $activity) => $this->hasEnded($activity));

        return $students->map(function (User $student) use ($ended) {
            $eligibleActivities = $ended->filter(fn (Activity $activity) => $activity->isEligibleFor($student));
            // one expected attendance per day of each activity (the days that are for them)
            $eligible = $eligibleActivities->sum(fn (Activity $activity) => $activity->endedDaysFor($student)->count());
            $attended = $eligibleActivities->flatMap(fn (Activity $activity) => $this->heldRecords(
                $activity,
                $student->attendances->where('activity_id', $activity->id)->whereIn('status', Attendance::ATTENDED)
            )->filter(fn (Attendance $record) => $activity->expects($student, $record->slot())));
            $count = $attended->unique(fn (Attendance $record) => $record->activity_id.'|'.$record->slot())->count();
            $lastSeen = $student->attendances->sortByDesc('check_in_time')->first();

            return [
                'user' => $student,
                'eligible' => $eligible,
                'attended' => $count,
                'missed' => max(0, $eligible - $count),
                'attendance_rate' => $eligible ? round($count / $eligible * 100, 2) : null,
                'last_attended' => $lastSeen?->check_in_time,
            ];
        });
    }

    /** Totals for the dashboard tiles. */
    public function summary(Collection $activityStats, Collection $students): array
    {
        $ended = $activityStats->where('ended', true);
        $expected = $ended->sum('expected');
        $attended = $ended->sum('present');
        $absent = max(0, $expected - $attended);

        return [
            'students' => $students->count(),
            'activities' => $activityStats->count(),
            'completed' => $ended->count(),
            'upcoming' => $activityStats->where('ended', false)->count(),
            'attended' => $attended,
            'absent' => $absent,
            'attendance_rate' => $expected ? round($attended / $expected * 100, 2) : null,
            'absence_rate' => $expected ? round($absent / $expected * 100, 2) : null,
        ];
    }

    /**
     * Everything an analytics page shows (Program Head and Activity Organizer): the totals, attendance per activity
     * over time, by year level and by program, each student's rolling average analysis
     * and the students with the lowest attendance.
     */
    public function analytics(Collection $students, Collection $activities): array
    {
        $activityStats = $this->activityStats($activities, $students);
        $studentStats = $this->studentStats($students, $activities);

        // totals of a group of students: attended / eligible
        $rates = function (Collection $group): array {
            $eligible = $group->sum('eligible');
            $attended = $group->sum('attended');

            return [
                'students' => $group->count(),
                'eligible' => $eligible,
                'attended' => $attended,
                'attendance_rate' => $eligible ? round($attended / $eligible * 100, 2) : null,
            ];
        };

        return [
            'summary' => $this->summary($activityStats, $students),
            // oldest first, only activities that have taken place
            'trend' => $activityStats->where('ended', true)->reverse()->map(fn (array $item) => [
                'id' => $item['activity']->id,
                'title' => $item['activity']->title,
                'date' => Present::date($item['activity']->start_date, 'M d'),
                'expected' => $item['expected'],
                'attended' => $item['present'],
                'attendance_rate' => $item['attendance_rate'],
            ])->filter(fn (array $item) => $item['attendance_rate'] !== null)->values(),
            'byYearLevel' => collect(Enrollment::YEAR_LEVELS)->map(fn (string $label, int $level) => [
                'label' => $label,
                ...$rates($studentStats->filter(fn (array $item) => $item['user']->currentEnrollment?->year_level === $level)),
            ])->values(),
            'byProgram' => $studentStats->groupBy(fn (array $item) => $item['user']->program?->abbreviation ?? 'No program')
                ->map(fn (Collection $group, string $program) => ['label' => $program, ...$rates($group)])
                ->sortBy('label')
                ->values(),
            'needsAttention' => $studentStats
                ->filter(fn (array $item) => $item['attendance_rate'] !== null)
                ->sortBy('attendance_rate')
                ->take(10)
                ->map(fn (array $item) => [
                    'id' => $item['user']->id,
                    'name' => $item['user']->name,
                    'program' => $item['user']->program?->abbreviation,
                    'year_level' => Enrollment::yearLevelLabel($item['user']->currentEnrollment?->year_level),
                    'attendance_rate' => $item['attendance_rate'],
                    'missed' => $item['missed'],
                ])->values(),
            // each student's analysis (RollingAverageResource): the page works out the average and who is below the threshold
            'analyses' => $this->analyses($students),
        ];
    }

    /**
     * Each student's attendance at the given activities (studentStats) with their analysis under 'analysis'
     * (a students / participants list: StudentAttendanceResource).
     */
    public function studentStatsWithAnalysis(Collection $students, Collection $activities): Collection
    {
        $analyses = $this->analyses($students)->keyBy(fn (array $analysis) => $analysis['user']->id);

        return $this->studentStats($students, $activities)
            ->map(fn (array $item) => [...$item, 'analysis' => $analyses[$item['user']->id]])
            ->values();
    }

    /** The rolling average analysis of each student (the same as the dashboards). */
    public function analyses(Collection $students): Collection
    {
        return $this->analyses->analyzeMany($students);
    }

    /**
     * One activity's roster: every given student it is open to, with their attendance.
     * Status: present, absent (the activity, or their days of it, ended without them) or waiting (not ended yet).
     */
    public function roster(Activity $activity, Collection $students): Collection
    {
        return $students
            ->filter(fn (User $student) => $activity->isEligibleFor($student))
            ->map(function (User $student) use ($activity) {
                /** @var Attendance|null $record */
                $record = $student->attendances->firstWhere('activity_id', $activity->id);
                $status = $record && $record->attended()
                    ? $record->status
                    : ($this->hasEnded($activity->narrowedTo($student)) ? 'absent' : 'waiting');

                return ['user' => $student, 'record' => $record, 'status' => $status];
            })
            ->values();
    }
}
